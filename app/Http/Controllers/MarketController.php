<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Location;
use App\Models\MarketAsset;
use App\Models\MarketData;
use App\Models\MarketNews;
use App\Models\MarketProvider;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\MarketDataSpreadsheetService;
use App\Services\Markets\MarketProviderRegistry;
use App\Services\Markets\MarketSyncService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketController extends Controller
{
    public function __construct(
        private MarketSyncService $syncService,
        private MarketProviderRegistry $registry,
    ) {
    }

    public function index(Request $request)
    {
        $this->syncService->ensureCatalogueSeeded();

        $category = (string) $request->get('category', 'all');
        $instrumentType = (string) $request->get('instrument_type', 'all');
        $search = trim((string) $request->get('search', ''));
        $freshness = (string) $request->get('freshness', 'all');

        $query = MarketAsset::query()
            ->where('is_active', true)
            ->with('latestQuote');

        if ($category !== 'all' && array_key_exists($category, MarketAsset::CATEGORIES)) {
            $query->where('category', $category);
        }

        if ($instrumentType !== 'all' && array_key_exists($instrumentType, MarketAsset::INSTRUMENT_TYPES)) {
            $query->where('instrument_type', $instrumentType);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('symbol', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('exchange', 'like', "%{$search}%");
            });
        }

        $assets = $query->orderByDesc('is_benchmark')
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        if ($freshness !== 'all') {
            $assets = $assets->filter(function (MarketAsset $asset) use ($freshness) {
                $resolved = $asset->latestQuote?->resolvedFreshness() ?? 'unavailable';

                return $resolved === $freshness;
            })->values();
        }

        $allQuotes = MarketAsset::query()
            ->where('is_active', true)
            ->with('latestQuote')
            ->get();

        $user = $request->user();
        $movers = $allQuotes->filter(
            fn (MarketAsset $a) => $a->latestQuote
                && $a->latestQuote->price !== null
                && $a->latestQuote->percentage_change !== null
                && $a->canViewQuoteForUser($user, $a->latestQuote)
        );

        $topGainers = $movers->sortByDesc(fn ($a) => $a->latestQuote->percentage_change)->take(4)->values();
        $topLosers = $movers->sortBy(fn ($a) => $a->latestQuote->percentage_change)->take(4)->values();

        $watchlistIds = $user
            ? $user->marketWatchlists()->pluck('market_asset_id')->all()
            : [];

        $providers = MarketProvider::query()->get()->keyBy('provider_key');

        $comparableDefault = $allQuotes
            ->filter(
                fn (MarketAsset $a) => $a->latestQuote
                    && $a->latestQuote->price !== null
                    && $a->canViewQuoteForUser($user, $a->latestQuote)
                    && $this->syncService->resolveHistoryProviderKey($a) !== null
            )
            ->take(3)
            ->pluck('symbol')
            ->values()
            ->all();

        $recentNews = MarketNews::query()
            ->orderByDesc('published_at')
            ->limit(4)
            ->get();

        $lastGlobalSync = MarketProvider::query()
            ->where('provider_key', '!=', 'rss_news')
            ->max('last_synced_at');

        return view('markets.index', [
            'assets' => $assets,
            'topGainers' => $topGainers,
            'topLosers' => $topLosers,
            'watchlistIds' => $watchlistIds,
            'providers' => $providers,
            'comparableDefault' => $comparableDefault,
            'recentNews' => $recentNews,
            'lastGlobalSync' => $lastGlobalSync ? Carbon::parse($lastGlobalSync) : null,
            'filters' => [
                'category' => $category,
                'instrument_type' => $instrumentType,
                'search' => $search,
                'freshness' => $freshness,
            ],
        ]);
    }

    public function tickerData(Request $request)
    {
        $this->syncService->ensureCatalogueSeeded();

        $isAuthenticated = $request->user() !== null;
        $cacheKey = MarketSyncService::CACHE_KEY_TICKER . ($isAuthenticated ? ':auth' : ':public');

        $payload = Cache::remember($cacheKey, 60, function () use ($request, $isAuthenticated) {
            $assets = MarketAsset::query()
                ->where('is_active', true)
                ->with('latestQuote')
                ->orderByDesc('is_benchmark')
                ->get();

            return [
                'generated_at' => now()->toIso8601String(),
                'items' => $assets->map(function (MarketAsset $asset) use ($request, $isAuthenticated) {
                    $q = $asset->latestQuote;
                    $canView = $asset->canViewQuoteForUser($request->user(), $q);

                    return [
                        'symbol' => $asset->symbol,
                        'display_symbol' => $asset->shortTickerSymbol(),
                        'ticker_title' => $asset->displayTickerLabel(),
                        'name' => $asset->name,
                        'category' => $asset->category,
                        'instrument_type' => $asset->instrumentTypeLabel(),
                        'is_etf_proxy' => $asset->instrument_type === 'etf_proxy',
                        'currency' => $q?->currency ?? $asset->currency,
                        'price' => $canView ? $q?->price : null,
                        'formatted_price' => $canView ? $asset->formatPrice($q?->price) : '—',
                        'absolute_change' => $canView ? $q?->absolute_change : null,
                        'percentage_change' => $canView ? $q?->percentage_change : null,
                        'source' => $q?->source_name ?? $asset->primary_provider,
                        'freshness_status' => $canView ? ($q ? $q->resolvedFreshness() : 'unavailable') : 'restricted',
                        'freshness_label' => $canView ? ($q ? $q->freshnessLabel() : 'Unavailable') : ($isAuthenticated ? 'Production Restricted' : 'Unavailable'),
                        'availability_message' => $canView ? null : $asset->quoteAccessMessage($request->user(), $q),
                        'provider_timestamp' => $canView ? $q?->provider_timestamp?->diffForHumans() : null,
                        'retrieved_at' => $canView ? $q?->retrieved_at?->diffForHumans() : null,
                        'url' => route('markets.show', $asset->symbol),
                    ];
                })->values()->all(),
            ];
        });

        return response()->json($payload);
    }

    public function compareData(Request $request)
    {
        $symbols = array_filter(array_slice(
            explode(',', (string) $request->get('symbols', 'BTC-USD,ETH-USD,SOL-USD')),
            0,
            4
        ));

        $range = in_array($request->get('range'), ['7d', '30d', '90d'], true)
            ? (string) $request->get('range')
            : '30d';

        $datasets = [];
        $allLabels = [];

        foreach ($symbols as $sym) {
            $asset = MarketAsset::query()->where('symbol', strtoupper(trim($sym)))->with('latestQuote')->first();
            if (!$asset || !$asset->canViewQuoteForUser($request->user(), $asset->latestQuote)) {
                continue;
            }

            $points = $this->syncService->getOrSyncAssetHistory($asset, $range);
            if ($points === []) {
                continue;
            }

            $baseClose = (float) ($points[0]['close'] ?? 0);
            if ($baseClose <= 0.0) {
                continue;
            }

            $seriesByDate = [];
            foreach ($points as $pt) {
                $pct = round((((float) $pt['close'] - $baseClose) / $baseClose) * 100, 2);
                $seriesByDate[$pt['date']] = $pct;
                $allLabels[$pt['date']] = $pt['date'];
            }

            $datasets[] = [
                'symbol' => $asset->symbol,
                'display_symbol' => $asset->shortTickerSymbol(),
                'display_label' => $asset->displayTickerLabel(),
                'name' => $asset->name,
                'source' => $this->syncService->resolveHistoryProviderKey($asset),
                'series' => $seriesByDate,
            ];
        }

        ksort($allLabels);
        $labels = array_values($allLabels);

        $alignedDatasets = array_map(function ($ds) use ($labels) {
            $values = [];
            foreach ($labels as $lbl) {
                $values[] = $ds['series'][$lbl] ?? null;
            }

            return [
                'symbol' => $ds['symbol'],
                'name' => $ds['name'],
                'source' => $ds['source'],
                'data' => $values,
            ];
        }, $datasets);

        return response()->json([
            'labels' => $labels,
            'datasets' => $alignedDatasets,
            'range' => $range,
        ]);
    }

    public function show(Request $request, string $symbol)
    {
        $this->syncService->ensureCatalogueSeeded();

        $asset = MarketAsset::query()
            ->where('symbol', strtoupper($symbol))
            ->with('latestQuote')
            ->firstOrFail();

        $providerModel = MarketProvider::query()
            ->where('provider_key', $asset->primary_provider)
            ->first();

        $historyProviderKey = $this->syncService->resolveHistoryProviderKey($asset);
        $historyAdapter = $historyProviderKey ? $this->registry->get($historyProviderKey) : null;
        $canViewQuote = $asset->canViewQuoteForUser($request->user(), $asset->latestQuote);
        $supportedRanges = ($canViewQuote && $historyAdapter) ? $historyAdapter->supportedRanges() : [];

        $requestedRange = (string) $request->get('range', $supportedRanges[1] ?? ($supportedRanges[0] ?? '30d'));
        $selectedRange = in_array($requestedRange, $supportedRanges, true)
            ? $requestedRange
            : ($supportedRanges[0] ?? null);

        $historyPoints = [];
        $summaryStats = null;
        if ($canViewQuote && $selectedRange !== null) {
            $historyPoints = $this->syncService->getOrSyncAssetHistory($asset, $selectedRange);
            if ($historyPoints !== []) {
                $closes = array_column($historyPoints, 'close');
                $firstClose = (float) $closes[0];
                $lastClose = (float) $closes[count($closes) - 1];
                $summaryStats = [
                    'count' => count($closes),
                    'high' => max($closes),
                    'low' => min($closes),
                    'change_pct' => $firstClose > 0 ? round((($lastClose - $firstClose) / $firstClose) * 100, 2) : null,
                    'first_date' => $historyPoints[0]['date'],
                    'last_date' => $historyPoints[count($historyPoints) - 1]['date'],
                ];
            }
        }

        $effectiveProviderKey = $asset->latestQuote?->provider_key ?? $historyProviderKey ?? $asset->primary_provider;
        $effectiveProvider = MarketProvider::query()->where('provider_key', $effectiveProviderKey)->first() ?? $providerModel;
        $exportPermitted = (bool) (
            ($effectiveProvider?->export_permitted ?? false)
            && config("markets.providers.{$effectiveProviderKey}.export_permitted", false)
        );

        $inWatchlist = $request->user()
            ? $request->user()->marketWatchlists()->where('market_asset_id', $asset->id)->exists()
            : false;

        $userAlerts = $request->user()
            ? $request->user()->priceAlerts()->where('market_asset_id', $asset->id)->latest()->get()
            : collect();

        $categories = Category::query()->where('is_active', true)->orderBy('name')->get();
        $locations = Location::query()->orderBy('name')->get();
        $products = Product::query()->where('is_active', true)->orderBy('name')->get();

        return view('markets.show', [
            'asset' => $asset,
            'quote' => $canViewQuote ? $asset->latestQuote : null,
            'canViewQuote' => $canViewQuote,
            'provider' => $effectiveProvider,
            'historyProvider' => $historyProviderKey ? MarketProvider::query()->where('provider_key', $historyProviderKey)->first() : null,
            'supportedRanges' => $supportedRanges,
            'selectedRange' => $selectedRange,
            'historyPoints' => $historyPoints,
            'summaryStats' => $summaryStats,
            'exportPermitted' => $exportPermitted,
            'inWatchlist' => $inWatchlist,
            'userAlerts' => $userAlerts,
            'categories' => $categories,
            'locations' => $locations,
            'products' => $products,
        ]);
    }

    public function historyJson(Request $request, string $symbol)
    {
        $asset = MarketAsset::query()->where('symbol', strtoupper($symbol))->with('latestQuote')->firstOrFail();
        if (!$asset->canViewQuoteForUser($request->user(), $asset->latestQuote)) {
            return response()->json([
                'supported' => false,
                'message' => $asset->quoteAccessMessage($request->user(), $asset->latestQuote),
                'labels' => [],
                'data' => [],
            ], 403);
        }

        $historyProviderKey = $this->syncService->resolveHistoryProviderKey($asset);
        $adapter = $historyProviderKey ? $this->registry->get($historyProviderKey) : null;
        $supportedRanges = $adapter ? $adapter->supportedRanges() : [];

        if ($supportedRanges === []) {
            return response()->json([
                'supported' => false,
                'message' => 'Historical series is unavailable for this provider/configuration.',
                'labels' => [],
                'data' => [],
            ]);
        }

        $range = (string) $request->get('range', $supportedRanges[0]);
        if (!in_array($range, $supportedRanges, true)) {
            $range = $supportedRanges[0];
        }

        $points = $this->syncService->getOrSyncAssetHistory($asset, $range);

        return response()->json([
            'supported' => true,
            'range' => $range,
            'source' => $adapter?->capabilities()['attribution_text'] ?? $historyProviderKey,
            'currency' => $asset->currency,
            'labels' => array_column($points, 'date'),
            'data' => array_column($points, 'close'),
            'points' => $points,
        ]);
    }

    public function exportDataset(Request $request, string $symbol, string $format): StreamedResponse
    {
        $asset = MarketAsset::query()->where('symbol', strtoupper($symbol))->with('latestQuote')->firstOrFail();
        $historyProviderKey = $this->syncService->resolveHistoryProviderKey($asset) ?? $asset->primary_provider;
        $provider = MarketProvider::query()->where('provider_key', $historyProviderKey)->first();

        $exportPermitted = $provider ? $provider->allowsExport() : false;

        if (!$exportPermitted) {
            abort(403, 'Dataset export is disabled because the external provider license does not permit redistribution.');
        }

        $supportedRanges = $this->registry->get($historyProviderKey)?->supportedRanges() ?? [];
        $range = (string) $request->get('range', $supportedRanges[1] ?? ($supportedRanges[0] ?? '30d'));
        if ($supportedRanges !== [] && !in_array($range, $supportedRanges, true)) {
            $range = $supportedRanges[0];
        }

        $points = $this->syncService->getOrSyncAssetHistory($asset, $range);
        if ($points === [] && $asset->latestQuote && $asset->latestQuote->price !== null) {
            $points[] = [
                'date' => ($asset->latestQuote->provider_timestamp ?? $asset->latestQuote->retrieved_at ?? now())->format('Y-m-d'),
                'open' => $asset->latestQuote->open_price,
                'high' => $asset->latestQuote->high_price,
                'low' => $asset->latestQuote->low_price,
                'close' => $asset->latestQuote->price,
                'volume' => $asset->latestQuote->volume,
            ];
        }

        if ($points === []) {
            abort(404, 'No historical observations available for export.');
        }

        $sourceAttribution = (string) ($provider?->attribution_text ?? $historyProviderKey);
        $headers = ['Symbol', 'Asset Name', 'Instrument Type', 'Date', 'Open', 'High', 'Low', 'Close', 'Volume', 'Currency', 'Source Attribution'];
        $rows = array_map(function (array $pt) use ($asset, $sourceAttribution) {
            return [
                MarketDataSpreadsheetService::sanitizeCell($asset->symbol),
                MarketDataSpreadsheetService::sanitizeCell($asset->name),
                MarketDataSpreadsheetService::sanitizeCell($asset->instrumentTypeLabel()),
                MarketDataSpreadsheetService::sanitizeCell($pt['date']),
                $pt['open'] ?? '',
                $pt['high'] ?? '',
                $pt['low'] ?? '',
                $pt['close'],
                $pt['volume'] ?? '',
                MarketDataSpreadsheetService::sanitizeCell($asset->currency),
                MarketDataSpreadsheetService::sanitizeCell($sourceAttribution),
            ];
        }, $points);

        $slug = Str::slug($asset->symbol);
        $timestamp = now()->format('Ymd-His');

        if ($format === 'xlsx') {
            $filename = "market-{$slug}-{$range}-{$timestamp}.xlsx";

            return response()->streamDownload(function () use ($headers, $rows) {
                $writer = new XlsxWriter();
                $writer->openToFile('php://output');
                $writer->addRow(Row::fromValues($headers));
                foreach ($rows as $row) {
                    $writer->addRow(Row::fromValues($row));
                }
                $writer->close();
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        $filename = "market-{$slug}-{$range}-{$timestamp}.csv";

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function saveToDatabank(Request $request, string $symbol)
    {
        $asset = MarketAsset::query()->where('symbol', strtoupper($symbol))->with('latestQuote')->firstOrFail();
        $providerKey = $asset->latestQuote?->provider_key ?? $asset->primary_provider;
        $provider = MarketProvider::query()->where('provider_key', $providerKey)->first();

        $exportPermitted = $provider ? $provider->allowsExport() : false;

        if (!$exportPermitted) {
            return back()->with('error', 'Saving to Databank is disabled because this source does not permit storage/redistribution.');
        }

        $quote = $asset->latestQuote;
        if (!$quote || $quote->price === null) {
            return back()->with('error', 'No valid quote is currently available to generate a dataset entry.');
        }

        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'product_id' => 'required|exists:products,id',
            'location_id' => 'required|exists:locations,id',
            'title' => 'nullable|string|max:180',
        ]);

        $price = round((float) $quote->price, 2);
        $minPrice = $quote->low_price !== null ? round((float) $quote->low_price, 2) : $price;
        $maxPrice = $quote->high_price !== null ? round((float) $quote->high_price, 2) : $price;
        if ($minPrice > $price) {
            $minPrice = $price;
        }
        if ($maxPrice < $price) {
            $maxPrice = $price;
        }

        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $dataset = MarketData::create([
            'user_id' => $user->id,
            'market_asset_id' => $asset->id,
            'title' => $validated['title'] ?: "{$asset->name} ({$asset->symbol}) Market Snapshot",
            'description' => "Generated from external market intelligence feed ({$quote->source_name}). Original quote: {$asset->formatPrice($quote->price)} ({$quote->freshnessLabel()}).",
            'product_id' => $validated['product_id'],
            'category_id' => $validated['category_id'],
            'location_id' => $validated['location_id'],
            'price' => $price,
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'demand_level' => 3,
            'supply_level' => 3,
            'source' => $provider?->attribution_text ?? $quote->source_name,
            'source_url' => $provider?->metadata['attribution_url'] ?? null,
            'data_date' => ($quote->provider_timestamp ?? $quote->retrieved_at ?? now())->toDateString(),
            'status' => $isAdmin ? 'approved' : 'pending',
            'source_type' => 'external_generated',
            'provenance_type' => 'external_generated',
            'measurement_unit' => $asset->currency,
            'approved_by' => $isAdmin ? $user->id : null,
            'approved_at' => $isAdmin ? now() : null,
        ]);

        AuditLogger::log(
            'market_data.generated_from_feed',
            "Generated market dataset #{$dataset->id} from {$asset->symbol} ({$providerKey})",
            'MarketData',
            $dataset->id,
            [
                'market_asset_id' => $asset->id,
                'symbol' => $asset->symbol,
                'provider_key' => $providerKey,
            ],
            $user,
            $request
        );

        return redirect()
            ->route('market-data.show', $dataset)
            ->with('success', $isAdmin
                ? 'Generated market dataset published to Databank.'
                : 'Generated market dataset submitted for admin approval.');
    }
}
