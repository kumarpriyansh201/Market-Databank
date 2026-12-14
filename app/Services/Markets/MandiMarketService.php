<?php

namespace App\Services\Markets;

use App\DTOs\MarketQuoteDTO;
use App\Models\ExternalPriceHistory;
use App\Models\MandiPrice;
use App\Models\MarketAsset;
use App\Services\Markets\Providers\DataGovInMandiProvider;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MandiMarketService
{
    public function __construct(
        private DataGovInMandiProvider $provider,
    ) {
    }

    /**
     * Synchronizes daily AGMARKNET observations across priority Indian states and general pages
     * using quota-aware pagination and record-hash deduplication without deleting older dates.
     *
     * @return array{fetched: int, upserted: int, skipped: int, states_covered: int, error: ?string}
     */
    public function syncDailyObservations(): array
    {
        if (!$this->provider->isConfigured()) {
            return [
                'fetched' => 0,
                'upserted' => 0,
                'skipped' => 0,
                'states_covered' => 0,
                'error' => 'DATA_GOV_IN_API_KEY is not configured.',
            ];
        }

        $spec = $this->provider->configSpec();
        $pageSize = max(50, min(1000, (int) ($spec['page_size'] ?? 500)));
        $maxStatePages = max(1, (int) ($spec['max_pages_per_state'] ?? 2));
        $maxGeneralPages = max(1, (int) ($spec['max_general_pages'] ?? 2));
        $priorityStates = (array) ($spec['priority_states'] ?? MandiPrice::PRIORITY_STATES);

        $now = now();
        $batch = [];
        $fetched = 0;
        $skipped = 0;
        $lastError = null;

        // 1. Paginate priority Indian states cleanly.
        foreach ($priorityStates as $state) {
            for ($page = 0; $page < $maxStatePages; $page++) {
                try {
                    $res = $this->provider->fetchPaginatedRecords($state, $page * $pageSize, $pageSize);
                } catch (\Throwable $e) {
                    $lastError = $e->getMessage();
                    break;
                }

                $records = $res['records'];
                $fetched += count($records);
                foreach ($records as $raw) {
                    $clean = $this->provider->normalizeRecord($raw, $now);
                    if ($clean === null) {
                        $skipped++;
                        continue;
                    }
                    $batch[$clean['record_hash']] = $clean;
                }

                if (count($records) < $pageSize || (($page + 1) * $pageSize) >= $res['total']) {
                    break;
                }
            }
        }

        // 2. Fetch bounded general pages to capture additional active Indian states.
        for ($page = 0; $page < $maxGeneralPages; $page++) {
            try {
                $res = $this->provider->fetchPaginatedRecords(null, $page * $pageSize, $pageSize);
            } catch (\Throwable $e) {
                $lastError ??= $e->getMessage();
                break;
            }

            $records = $res['records'];
            $fetched += count($records);
            foreach ($records as $raw) {
                $clean = $this->provider->normalizeRecord($raw, $now);
                if ($clean === null) {
                    $skipped++;
                    continue;
                }
                $batch[$clean['record_hash']] = $clean;
            }

            if (count($records) < $pageSize) {
                break;
            }
        }

        $upserted = 0;
        if ($batch !== []) {
            $ts = $now->toDateTimeString();
            $rows = array_map(function (array $row) use ($ts) {
                $row['created_at'] = $ts;
                $row['updated_at'] = $ts;

                return $row;
            }, array_values($batch));

            foreach (array_chunk($rows, 250) as $chunk) {
                MandiPrice::query()->upsert(
                    $chunk,
                    ['record_hash'],
                    ['min_price', 'max_price', 'modal_price', 'retrieved_at', 'updated_at']
                );
                $upserted += count($chunk);
            }
        }

        $statesCovered = MandiPrice::query()->distinct('state')->count('state');

        return [
            'fetched' => $fetched,
            'upserted' => $upserted,
            'skipped' => $skipped,
            'states_covered' => $statesCovered,
            'error' => ($upserted === 0 && $lastError !== null) ? $lastError : null,
        ];
    }

    /**
     * Derives an honest benchmark quote from stored daily AGMARKNET rows and accumulates daily history.
     */
    public function buildAssetQuoteFromLocalObservations(MarketAsset $asset): ?MarketQuoteDTO
    {
        $terms = (array) ($asset->metadata['commodity_terms'] ?? [$asset->provider_symbol ?: $asset->symbol]);
        if ($terms === []) {
            return null;
        }

        $latestDate = MandiPrice::query()
            ->where(function (Builder $q) use ($terms) {
                foreach ($terms as $idx => $term) {
                    $idx === 0
                        ? $q->where('commodity', 'like', "%{$term}%")
                        : $q->orWhere('commodity', 'like', "%{$term}%");
                }
            })
            ->max('arrival_date');

        if (!$latestDate) {
            return null;
        }

        $rows = MandiPrice::query()
            ->whereDate('arrival_date', $latestDate)
            ->where(function (Builder $q) use ($terms) {
                foreach ($terms as $idx => $term) {
                    $idx === 0
                        ? $q->where('commodity', 'like', "%{$term}%")
                        : $q->orWhere('commodity', 'like', "%{$term}%");
                }
            })
            ->get()
            ->map(fn (MandiPrice $m) => [
                'state' => $m->state,
                'district' => $m->district,
                'market' => $m->market,
                'commodity' => $m->commodity,
                'min_price' => $m->min_price,
                'max_price' => $m->max_price,
                'modal_price' => $m->modal_price,
                'arrival_date' => $m->arrival_date?->toDateString(),
            ])
            ->all();

        $dto = $this->provider->buildBenchmarkDto($rows, $asset, $asset->symbol);
        if ($dto !== null && $dto->price !== null) {
            $observed = Carbon::parse((string) $latestDate, 'Asia/Kolkata');
            ExternalPriceHistory::query()->upsert([
                [
                    'market_asset_id' => $asset->id,
                    'provider_key' => 'data_gov_in',
                    'interval' => '1d',
                    'observed_date' => $observed->toDateString(),
                    'observed_at' => $observed->endOfDay()->toDateTimeString(),
                    'open' => null,
                    'high' => $dto->high,
                    'low' => $dto->low,
                    'close' => $dto->price,
                    'volume' => null,
                    'currency' => 'INR',
                    'source_name' => 'AGMARKNET / data.gov.in',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ], ['market_asset_id', 'provider_key', 'interval', 'observed_at'], ['high', 'low', 'close', 'updated_at']);
        }

        return $dto;
    }

    /**
     * Returns cascading dropdown options matching current selections without N+1 queries.
     *
     * @return array{states: array<int, string>, districts: array<int, string>, markets: array<int, string>, commodities: array<int, string>, varieties: array<int, string>}
     */
    public function getFilterOptions(array $filters = []): array
    {
        $states = MandiPrice::query()->select('state')->distinct()->orderBy('state')->pluck('state')->all();

        $districtQuery = MandiPrice::query()->select('district')->distinct();
        if (!empty($filters['state']) && $filters['state'] !== 'all') {
            $districtQuery->where('state', $filters['state']);
        }
        $districts = $districtQuery->orderBy('district')->pluck('district')->all();

        $marketQuery = MandiPrice::query()->select('market')->distinct();
        if (!empty($filters['state']) && $filters['state'] !== 'all') {
            $marketQuery->where('state', $filters['state']);
        }
        if (!empty($filters['district']) && $filters['district'] !== 'all') {
            $marketQuery->where('district', $filters['district']);
        }
        $markets = $marketQuery->orderBy('market')->pluck('market')->all();

        $commodities = MandiPrice::query()->select('commodity')->distinct()->orderBy('commodity')->pluck('commodity')->all();

        $varietyQuery = MandiPrice::query()->select('variety')->distinct();
        if (!empty($filters['commodity']) && $filters['commodity'] !== 'all') {
            $term = trim((string) $filters['commodity']);
            $varietyQuery->where(function (Builder $q) use ($term) {
                $q->where('commodity', $term)->orWhere('commodity', 'like', "%{$term}%");
            });
        }
        if (!empty($filters['state']) && $filters['state'] !== 'all') {
            $varietyQuery->where('state', $filters['state']);
        }
        $varieties = $varietyQuery->orderBy('variety')->pluck('variety')->all();

        return compact('states', 'districts', 'markets', 'commodities', 'varieties');
    }

    /**
     * Returns genuine historical daily points only when >1 distinct observation dates exist
     * for a specific commodity slice, avoiding misleading mixed-commodity averages.
     *
     * @return array{supported: bool, distinct_dates: int, distinct_varieties: int, labels: array<int, string>, modal: array<int, float>, min: array<int, float>, max: array<int, float>, commodity_label: ?string, unit: string}
     */
    public function getHistoricalSeries(array $filters = []): array
    {
        if (empty($filters['commodity']) || $filters['commodity'] === 'all') {
            return [
                'supported' => false,
                'distinct_dates' => 0,
                'distinct_varieties' => 0,
                'labels' => [],
                'modal' => [],
                'min' => [],
                'max' => [],
                'commodity_label' => null,
                'unit' => 'INR/quintal',
            ];
        }

        $query = MandiPrice::query()->applyFilters($filters);
        $distinctVarieties = (clone $query)->distinct('variety')->count('variety');

        $rows = (clone $query)
            ->select([
                'arrival_date',
                DB::raw('ROUND(AVG(modal_price), 2) as avg_modal'),
                DB::raw('MIN(min_price) as floor_min'),
                DB::raw('MAX(max_price) as peak_max'),
            ])
            ->whereNotNull('modal_price')
            ->groupBy('arrival_date')
            ->orderBy('arrival_date')
            ->get();

        $distinctDates = $rows->count();

        return [
            'supported' => $distinctDates > 1,
            'distinct_dates' => $distinctDates,
            'distinct_varieties' => $distinctVarieties,
            'labels' => $rows->map(fn ($r) => Carbon::parse($r->arrival_date)->format('Y-m-d'))->all(),
            'modal' => $rows->map(fn ($r) => (float) $r->avg_modal)->all(),
            'min' => $rows->map(fn ($r) => $r->floor_min !== null ? (float) $r->floor_min : null)->all(),
            'max' => $rows->map(fn ($r) => $r->peak_max !== null ? (float) $r->peak_max : null)->all(),
            'commodity_label' => (string) $filters['commodity'],
            'unit' => 'INR/quintal',
        ];
    }
}
