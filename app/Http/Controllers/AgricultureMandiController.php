<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Location;
use App\Models\MandiPrice;
use App\Models\MarketData;
use App\Models\MarketProvider;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\MarketDataSpreadsheetService;
use App\Services\Markets\MandiMarketService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgricultureMandiController extends Controller
{
    public function __construct(
        private MandiMarketService $mandiService,
    ) {
    }

    public function index(Request $request)
    {
        $filters = $this->extractFilters($request);

        $provider = MarketProvider::query()->where('provider_key', 'data_gov_in')->first();
        $publicDisplayPermitted = (bool) config('markets.providers.data_gov_in.public_display_permitted', true);
        $exportPermitted = (bool) (
            ($provider?->export_permitted ?? true)
            && config('markets.providers.data_gov_in.export_permitted', true)
        );
        $canViewMandi = ($request->user() !== null || $publicDisplayPermitted) && ($provider === null || $provider->is_enabled);

        $query = MandiPrice::query()->applyFilters($filters);
        $hasCommodityFilter = filled($filters['commodity']) && $filters['commodity'] !== 'all';

        $summary = [
            'has_commodity_filter' => $hasCommodityFilter,
            'total_records' => (clone $query)->count(),
            'distinct_mandis' => (clone $query)->distinct('market')->count('market'),
            'distinct_districts' => (clone $query)->distinct('district')->count('district'),
            'distinct_states' => (clone $query)->distinct('state')->count('state'),
            'distinct_commodities' => (clone $query)->distinct('commodity')->count('commodity'),
            'distinct_varieties' => (clone $query)->distinct('variety')->count('variety'),
            'anomalous_low_count' => (clone $query)->where(function ($sub) {
                $sub->where('modal_price', '<', 100)->orWhere('min_price', '<', 100);
            })->count(),
            'avg_modal' => $hasCommodityFilter ? (clone $query)->whereNotNull('modal_price')->avg('modal_price') : null,
            'min_price' => $hasCommodityFilter ? (clone $query)->whereNotNull('min_price')->min('min_price') : null,
            'max_price' => $hasCommodityFilter ? (clone $query)->whereNotNull('max_price')->max('max_price') : null,
            'latest_arrival' => (clone $query)->max('arrival_date'),
        ];

        $records = $canViewMandi
            ? (clone $query)
                ->orderByDesc('arrival_date')
                ->orderBy('state')
                ->orderBy('market')
                ->orderBy('commodity')
                ->paginate(25)
                ->withQueryString()
            : MandiPrice::query()->whereRaw('1 = 0')->paginate(25);

        $filterOptions = $canViewMandi
            ? $this->mandiService->getFilterOptions($filters)
            : ['states' => [], 'districts' => [], 'markets' => [], 'commodities' => [], 'varieties' => []];

        $history = ($canViewMandi && filled($filters['commodity']) && $filters['commodity'] !== 'all')
            ? $this->mandiService->getHistoricalSeries($filters)
            : ['supported' => false, 'distinct_dates' => 0, 'distinct_varieties' => 0, 'labels' => [], 'modal' => [], 'min' => [], 'max' => [], 'commodity_label' => null, 'unit' => 'INR/quintal'];

        $user = $request->user();
        $canSaveDataset = $user !== null && ($user->isAdmin() || $user->isContributor());

        return view('markets.agriculture', [
            'records' => $records,
            'summary' => $summary,
            'filters' => $filters,
            'filterOptions' => $filterOptions,
            'priorityStates' => MandiPrice::PRIORITY_STATES,
            'provider' => $provider,
            'canViewMandi' => $canViewMandi,
            'exportPermitted' => $exportPermitted && $canViewMandi,
            'history' => $history,
            'canSaveDataset' => $canSaveDataset,
            'categories' => $canSaveDataset ? Category::orderBy('name')->get() : collect(),
            'products' => $canSaveDataset ? Product::orderBy('name')->get() : collect(),
            'locations' => $canSaveDataset ? Location::orderBy('name')->get() : collect(),
        ]);
    }

    public function historyJson(Request $request): JsonResponse
    {
        $provider = MarketProvider::query()->where('provider_key', 'data_gov_in')->first();
        $publicDisplayPermitted = (bool) config('markets.providers.data_gov_in.public_display_permitted', true);
        if (($request->user() === null && !$publicDisplayPermitted) || ($provider && !$provider->is_enabled)) {
            abort(403, 'Agriculture mandi data is currently disabled or restricted.');
        }

        $filters = $this->extractFilters($request);

        return response()->json($this->mandiService->getHistoricalSeries($filters));
    }

    public function export(Request $request, string $format): StreamedResponse
    {
        $provider = MarketProvider::query()->where('provider_key', 'data_gov_in')->first();
        $exportPermitted = (bool) (
            ($provider?->export_permitted ?? true)
            && config('markets.providers.data_gov_in.export_permitted', true)
            && ($provider === null || $provider->is_enabled)
        );

        if (!$exportPermitted) {
            abort(403, 'Mandi dataset export is currently disabled or restricted by provider settings.');
        }

        $filters = $this->extractFilters($request);
        $query = MandiPrice::query()
            ->applyFilters($filters)
            ->orderByDesc('arrival_date')
            ->orderBy('state')
            ->orderBy('market')
            ->orderBy('commodity')
            ->limit(5000);

        if ((clone $query)->count() === 0) {
            abort(404, 'No matching agricultural mandi observations available to export.');
        }

        $headers = [
            'State',
            'District',
            'Market / Mandi',
            'Commodity',
            'Variety',
            'Grade',
            'Min Price',
            'Max Price',
            'Modal Price',
            'Currency',
            'Unit',
            'Arrival Date',
            'Source Attribution',
            'License Terms',
            'Retrieved At',
        ];

        $licenseText = 'Open Government Data India (NDSAP / GODL) - Resource 9ef84268-d588-465a-a308-a864a43d0070';
        $mapRow = static fn (MandiPrice $m): array => [
            MarketDataSpreadsheetService::sanitizeCell($m->state),
            MarketDataSpreadsheetService::sanitizeCell($m->district),
            MarketDataSpreadsheetService::sanitizeCell($m->market),
            MarketDataSpreadsheetService::sanitizeCell($m->commodity),
            MarketDataSpreadsheetService::sanitizeCell($m->variety),
            MarketDataSpreadsheetService::sanitizeCell($m->grade),
            $m->min_price !== null ? round((float) $m->min_price, 2) : '',
            $m->max_price !== null ? round((float) $m->max_price, 2) : '',
            $m->modal_price !== null ? round((float) $m->modal_price, 2) : '',
            MarketDataSpreadsheetService::sanitizeCell($m->currency),
            MarketDataSpreadsheetService::sanitizeCell($m->unit),
            MarketDataSpreadsheetService::sanitizeCell($m->arrival_date?->toDateString() ?? ''),
            MarketDataSpreadsheetService::sanitizeCell($m->source_name),
            MarketDataSpreadsheetService::sanitizeCell($licenseText),
            MarketDataSpreadsheetService::sanitizeCell($m->retrieved_at?->toIso8601String() ?? ''),
        ];

        $timestamp = now()->format('Ymd-His');

        if ($format === 'xlsx') {
            $filename = "agmarknet-mandi-prices-{$timestamp}.xlsx";

            return response()->streamDownload(function () use ($headers, $query, $mapRow) {
                $writer = new XlsxWriter();
                $writer->openToFile('php://output');
                $writer->addRow(Row::fromValues($headers));
                foreach ($query->cursor() as $record) {
                    $writer->addRow(Row::fromValues($mapRow($record)));
                }
                $writer->close();
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        $filename = "agmarknet-mandi-prices-{$timestamp}.csv";

        return response()->streamDownload(function () use ($headers, $query, $mapRow) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($query->cursor() as $record) {
                fputcsv($out, $mapRow($record));
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function saveDataset(Request $request)
    {
        $provider = MarketProvider::query()->where('provider_key', 'data_gov_in')->first();
        $exportPermitted = (bool) (
            ($provider?->export_permitted ?? true)
            && config('markets.providers.data_gov_in.export_permitted', true)
            && ($provider === null || $provider->is_enabled)
        );

        if (!$exportPermitted) {
            return back()->with('error', 'Dataset generation from AGMARKNET is disabled.');
        }

        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'product_id' => 'required|exists:products,id',
            'location_id' => 'required|exists:locations,id',
            'title' => 'nullable|string|max:180',
            'state' => 'nullable|string|max:100',
            'district' => 'nullable|string|max:120',
            'market' => 'nullable|string|max:160',
            'commodity' => 'nullable|string|max:160',
            'variety' => 'nullable|string|max:120',
            'search' => 'nullable|string|max:120',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
        ]);

        $filters = [
            'state' => (string) ($validated['state'] ?? 'all'),
            'district' => (string) ($validated['district'] ?? 'all'),
            'market' => (string) ($validated['market'] ?? 'all'),
            'commodity' => (string) ($validated['commodity'] ?? 'all'),
            'variety' => (string) ($validated['variety'] ?? 'all'),
            'search' => trim((string) ($validated['search'] ?? '')),
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
        ];

        $query = MandiPrice::query()->applyFilters($filters)->whereNotNull('modal_price');
        $count = (clone $query)->count();

        if ($count === 0) {
            return back()->with('error', 'No valid agricultural mandi observations match the current filters.');
        }

        $avgModal = round((float) (clone $query)->avg('modal_price'), 2);
        $minVal = (clone $query)->whereNotNull('min_price')->min('min_price');
        $maxVal = (clone $query)->whereNotNull('max_price')->max('max_price');
        $minPrice = $minVal !== null ? round((float) $minVal, 2) : $avgModal;
        $maxPrice = $maxVal !== null ? round((float) $maxVal, 2) : $avgModal;
        $latestArrival = (clone $query)->max('arrival_date');
        $dataDate = $latestArrival ? Carbon::parse((string) $latestArrival)->toDateString() : now()->toDateString();

        $scopeParts = array_filter([
            $filters['commodity'] !== 'all' ? $filters['commodity'] : null,
            $filters['variety'] !== 'all' ? $filters['variety'] : null,
            $filters['market'] !== 'all' ? $filters['market'] : null,
            $filters['state'] !== 'all' ? $filters['state'] : 'All States',
        ]);
        $scopeLabel = implode(' · ', $scopeParts);

        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $dataset = MarketData::create([
            'user_id' => $user->id,
            'title' => trim((string) ($validated['title'] ?? '')) ?: "AGMARKNET Mandi Snapshot ({$scopeLabel})",
            'description' => "Generated from {$count} verified AGMARKNET/data.gov.in daily mandi observations ({$scopeLabel}). Unit: INR per Quintal (100 kg). License: Open Government Data India (NDSAP). Avg Modal: ₹" . number_format($avgModal, 2) . '/quintal.',
            'product_id' => $validated['product_id'],
            'category_id' => $validated['category_id'],
            'location_id' => $validated['location_id'],
            'price' => $avgModal,
            'min_price' => min($minPrice, $avgModal),
            'max_price' => max($maxPrice, $avgModal),
            'demand_level' => 3,
            'supply_level' => 3,
            'source' => 'AGMARKNET / data.gov.in (OGD NDSAP - Resource 9ef84268-d588-465a-a308-a864a43d0070)',
            'source_url' => config('markets.providers.data_gov_in.attribution_url'),
            'data_date' => $dataDate,
            'status' => $isAdmin ? 'approved' : 'pending',
            'source_type' => 'external_generated',
            'provenance_type' => 'external_generated',
            'measurement_unit' => 'INR/quintal',
            'approved_by' => $isAdmin ? $user->id : null,
            'approved_at' => $isAdmin ? now() : null,
        ]);

        AuditLogger::log(
            'market_data.generated_from_mandi',
            "Generated agricultural mandi dataset #{$dataset->id} ({$scopeLabel}, {$count} observations)",
            'MarketData',
            $dataset->id,
            [
                'resource_id' => MandiPrice::RESOURCE_ID,
                'observations' => $count,
                'filters' => array_filter($filters, fn ($v) => filled($v) && $v !== 'all'),
            ],
            $user,
            $request
        );

        return redirect()
            ->route('market-data.show', $dataset)
            ->with('success', $isAdmin
                ? 'Agricultural mandi dataset published to Databank.'
                : 'Agricultural mandi dataset submitted for admin approval.');
    }

    /**
     * @return array<string, mixed>
     */
    private function extractFilters(Request $request): array
    {
        return [
            'state' => trim((string) $request->get('state', 'all')) ?: 'all',
            'district' => trim((string) $request->get('district', 'all')) ?: 'all',
            'market' => trim((string) $request->get('market', 'all')) ?: 'all',
            'commodity' => trim((string) $request->get('commodity', 'all')) ?: 'all',
            'variety' => trim((string) $request->get('variety', 'all')) ?: 'all',
            'search' => trim((string) $request->get('search', '')),
            'date_from' => $request->filled('date_from') ? (string) $request->get('date_from') : null,
            'date_to' => $request->filled('date_to') ? (string) $request->get('date_to') : null,
        ];
    }
}
