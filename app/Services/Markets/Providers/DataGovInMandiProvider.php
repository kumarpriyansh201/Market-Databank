<?php

namespace App\Services\Markets\Providers;

use App\DTOs\MarketQuoteDTO;
use App\Models\MarketAsset;
use App\Models\MandiPrice;
use Carbon\Carbon;
use RuntimeException;

class DataGovInMandiProvider extends AbstractHttpMarketProvider
{
    public function providerKey(): string
    {
        return 'data_gov_in';
    }

    protected function resolveApiKey(): ?string
    {
        return config('services.data_gov_in.key');
    }

    /**
     * Fetches a single paginated page from the official Data.gov.in AGMARKNET resource.
     *
     * @return array{total: int, count: int, updated_date: ?string, records: array<int, array<string, mixed>>}
     */
    public function fetchPaginatedRecords(
        ?string $state = null,
        int $offset = 0,
        int $limit = 500,
        ?string $commodity = null
    ): array {
        $apiKey = $this->resolveApiKey();
        if (blank($apiKey)) {
            return ['total' => 0, 'count' => 0, 'updated_date' => null, 'records' => []];
        }

        $baseUrl = (string) ($this->configSpec()['base_url'] ?? 'https://api.data.gov.in/resource/9ef84268-d588-465a-a308-a864a43d0070');
        $query = [
            'api-key' => $apiKey,
            'format' => 'json',
            'offset' => max(0, $offset),
            'limit' => max(1, min(1000, $limit)),
        ];

        if (filled($state)) {
            $query['filters[state]'] = trim($state);
        }

        if (filled($commodity)) {
            $query['filters[commodity]'] = trim($commodity);
        }

        $response = $this->httpGet($baseUrl, $query);
        $payload = $response->json();

        if (!is_array($payload)) {
            throw new RuntimeException('Unexpected non-JSON response from Data.gov.in AGMARKNET.');
        }

        if (($payload['status'] ?? 'ok') === 'error') {
            $msg = (string) ($payload['message'] ?? 'Unknown Data.gov.in API error');
            throw new RuntimeException("Data.gov.in API error: {$msg}");
        }

        $records = $payload['records'] ?? [];

        return [
            'total' => (int) ($payload['total'] ?? (is_array($records) ? count($records) : 0)),
            'count' => (int) ($payload['count'] ?? (is_array($records) ? count($records) : 0)),
            'updated_date' => isset($payload['updated_date']) ? (string) $payload['updated_date'] : null,
            'records' => is_array($records) ? $records : [],
        ];
    }

    /**
     * Normalizes a raw Data.gov.in mandi row into a validated table-ready structure.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>|null
     */
    public function normalizeRecord(array $record, ?Carbon $retrievedAt = null): ?array
    {
        $state = trim((string) ($record['state'] ?? ''));
        $district = trim((string) ($record['district'] ?? ''));
        $market = trim((string) ($record['market'] ?? ''));
        $commodity = trim((string) ($record['commodity'] ?? ''));
        $variety = trim((string) ($record['variety'] ?? ''));
        $grade = trim((string) ($record['grade'] ?? ''));

        if ($state === '' || $market === '' || $commodity === '') {
            return null;
        }

        if ($district === '') {
            $district = $market;
        }
        if ($variety === '') {
            $variety = 'Standard';
        }
        if ($grade === '') {
            $grade = 'FAQ';
        }

        $minPrice = $this->positiveFloat($record['min_price'] ?? null);
        $maxPrice = $this->positiveFloat($record['max_price'] ?? null);
        $modalPrice = $this->positiveFloat($record['modal_price'] ?? null);

        if ($modalPrice === null && $minPrice === null && $maxPrice === null) {
            return null;
        }

        $arrival = $this->parseArrivalDate((string) ($record['arrival_date'] ?? ''));
        if ($arrival === null) {
            return null;
        }

        $arrivalDate = $arrival->toDateString();
        $now = $retrievedAt ?? now();
        $resourceId = (string) ($this->configSpec()['resource_id'] ?? MandiPrice::RESOURCE_ID);

        return [
            'state' => mb_substr($state, 0, 100),
            'district' => mb_substr($district, 0, 120),
            'market' => mb_substr($market, 0, 160),
            'commodity' => mb_substr($commodity, 0, 160),
            'variety' => mb_substr($variety, 0, 120),
            'grade' => mb_substr($grade, 0, 80),
            'min_price' => $minPrice !== null ? round($minPrice, 2) : null,
            'max_price' => $maxPrice !== null ? round($maxPrice, 2) : null,
            'modal_price' => $modalPrice !== null ? round($modalPrice, 2) : null,
            'currency' => 'INR',
            'unit' => 'quintal',
            'arrival_date' => $arrivalDate,
            'source_name' => 'AGMARKNET / data.gov.in',
            'resource_id' => $resourceId,
            'record_hash' => MandiPrice::computeRecordHash($state, $district, $market, $commodity, $variety, $grade, $arrivalDate),
            'retrieved_at' => $now->toDateTimeString(),
        ];
    }

    public function fetchQuote(string $symbol, string $currency = 'INR', ?MarketAsset $asset = null): ?MarketQuoteDTO
    {
        $apiKey = $this->resolveApiKey();
        if (blank($apiKey)) {
            return null;
        }

        $terms = $asset?->metadata['commodity_terms'] ?? [
            (string) ($asset?->provider_symbol ?: $symbol),
        ];

        $normalizedRows = [];
        foreach ($terms as $term) {
            $page = $this->fetchPaginatedRecords(null, 0, 50, (string) $term);
            foreach ($page['records'] as $raw) {
                $clean = $this->normalizeRecord($raw);
                if ($clean !== null && $clean['modal_price'] !== null) {
                    $normalizedRows[] = $clean;
                }
            }
            if ($normalizedRows !== []) {
                break;
            }
        }

        return $this->buildBenchmarkDto($normalizedRows, $asset, $symbol);
    }

    /**
     * Builds an honest end-of-day benchmark MarketQuoteDTO from normalized AGMARKNET rows.
     *
     * @param array<int, array<string, mixed>> $normalizedRows
     */
    public function buildBenchmarkDto(array $normalizedRows, ?MarketAsset $asset, string $fallbackSymbol): ?MarketQuoteDTO
    {
        if ($normalizedRows === []) {
            return null;
        }

        $modals = [];
        $mins = [];
        $maxs = [];
        $latestArrival = null;
        $sampleMarket = null;
        $stateCount = [];

        foreach ($normalizedRows as $row) {
            $modal = $this->positiveFloat($row['modal_price'] ?? null);
            if ($modal !== null) {
                $modals[] = $modal;
                $sampleMarket ??= trim(($row['market'] ?? '') . ', ' . ($row['state'] ?? ''), ', ');
            }
            if (($min = $this->positiveFloat($row['min_price'] ?? null)) !== null) {
                $mins[] = $min;
            }
            if (($max = $this->positiveFloat($row['max_price'] ?? null)) !== null) {
                $maxs[] = $max;
            }
            if (!empty($row['state'])) {
                $stateCount[$row['state']] = true;
            }
            if (!empty($row['arrival_date'])) {
                $ts = Carbon::parse((string) $row['arrival_date'], 'Asia/Kolkata')->endOfDay();
                if ($latestArrival === null || $ts->greaterThan($latestArrival)) {
                    $latestArrival = $ts;
                }
            }
        }

        if ($modals === []) {
            return null;
        }

        $avgModal = round(array_sum($modals) / count($modals), 2);
        $states = count($stateCount);

        return new MarketQuoteDTO(
            assetSymbol: $asset?->symbol ?? strtoupper($fallbackSymbol),
            assetName: $asset?->name ?? "{$fallbackSymbol} (Indian Mandi Modal)",
            assetCategory: 'agriculture',
            exchange: $sampleMarket ? "AGMARKNET ({$sampleMarket})" : 'AGMARKNET India',
            currency: 'INR',
            price: $avgModal,
            priceChange: null,
            percentageChange: null,
            source: 'AGMARKNET / data.gov.in',
            providerTimestamp: $latestArrival ?? now('Asia/Kolkata'),
            retrievedAt: now(),
            freshnessStatus: 'end_of_day',
            open: null,
            high: $maxs !== [] ? max($maxs) : null,
            low: $mins !== [] ? min($mins) : null,
            previousClose: null,
            volume: null,
            marketStatus: 'Daily EOD (' . count($modals) . ' mandis' . ($states > 0 ? ", {$states} states" : '') . ')',
            precision: $asset?->precision ?? 2,
            providerKey: $this->providerKey(),
            meta: [
                'observations' => count($modals),
                'states_covered' => $states,
                'sample_mandi' => $sampleMarket,
                'unit' => 'INR/quintal',
            ],
        );
    }

    public function fetchHistory(string $symbol, string $interval = '1d', int $limit = 90, ?MarketAsset $asset = null): array
    {
        // Remote resource serves daily snapshots only; genuine historical series are built locally in mandi_prices.
        return [];
    }

    private function positiveFloat(mixed $value): ?float
    {
        $num = $this->nullableFloat($value);

        return ($num !== null && $num > 0.0) ? $num : null;
    }

    private function parseArrivalDate(string $value): ?Carbon
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        try {
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $trimmed) === 1) {
                return Carbon::createFromFormat('d/m/Y', $trimmed, 'Asia/Kolkata')->startOfDay();
            }

            return Carbon::parse($trimmed, 'Asia/Kolkata')->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
