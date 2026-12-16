@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', 'Live Markets - Market Databank')

@push('styles')
    @include('markets.partials._styles')
@endpush

@section('content')
<div class="{{ auth()->check() ? '' : 'container py-4' }}">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div class="page-header mb-0">
            <h1><i class="fas fa-broadcast-tower text-primary me-2"></i>Live Markets Intelligence</h1>
            <p class="text-muted mb-0">
                Real-time, delayed, and end-of-day external market feeds separated from contributor-uploaded datasets.
                @if($lastGlobalSync)
                    <span class="ms-1">Last sync: <strong>{{ $lastGlobalSync->diffForHumans() }}</strong></span>
                @endif
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('markets.agriculture') }}" class="btn-outline-modern btn-sm">
                <i class="fas fa-seedling me-1 text-success"></i> Indian Mandis (AGMARKNET)
            </a>
            <a href="{{ route('news.index') }}" class="btn-outline-modern btn-sm">
                <i class="fas fa-newspaper me-1"></i> Market News
            </a>
            @auth
                <a href="{{ route('watchlist.index') }}" class="btn-outline-modern btn-sm">
                    <i class="fas fa-star me-1 text-warning"></i> Watchlist
                </a>
                <a href="{{ route('alerts.index') }}" class="btn-primary-modern btn-sm">
                    <i class="fas fa-bell me-1"></i> Price Alerts
                </a>
            @else
                <button type="button" class="btn-primary-modern btn-sm" data-bs-toggle="modal" data-bs-target="#loginModal">
                    <i class="fas fa-sign-in-alt me-1"></i> Sign in for Watchlist & Alerts
                </button>
            @endauth
        </div>
    </div>

    <!-- Lightweight Auto-Polling Ticker Strip -->
    <div class="market-ticker-strip mb-4">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
            <span class="small fw-semibold text-uppercase" style="letter-spacing:0.6px;color:#5eead4;">
                <i class="fas fa-wave-square me-1"></i> Cached Benchmark Ticker
            </span>
            <span id="tickerPollStatus" class="small" style="color:#cbd5e1;">
                Auto-refreshing from backend cache every 60s
            </span>
        </div>
        <div id="liveTickerContainer" class="d-flex flex-wrap gap-2 align-items-center">
            @foreach($assets->where('is_benchmark', true)->filter(fn ($a) => $a->canViewQuoteForUser(auth()->user(), $a->latestQuote))->sortByDesc(fn ($a) => $a->latestQuote?->price !== null ? 1 : 0)->take(8) as $bAsset)
                @php($bq = $bAsset->latestQuote)
                <a href="{{ route('markets.show', $bAsset->symbol) }}"
                   title="{{ $bAsset->displayTickerLabel() }}"
                   class="text-decoration-none d-inline-flex align-items-center gap-2 px-2 py-1 rounded"
                   style="background:rgba(255,255,255,0.08);color:#f8fafc;">
                    <span class="fw-bold small">{{ $bAsset->shortTickerSymbol() }}</span>
                    <span class="small">{{ $bAsset->formatPrice($bq?->price) }}</span>
                    @if($bq?->percentage_change !== null)
                        <span class="small fw-semibold" style="color:{{ $bq->percentage_change >= 0 ? '#34d399' : '#f87171' }};">
                            {{ $bq->percentage_change >= 0 ? '+' : '' }}{{ number_format($bq->percentage_change, 2) }}%
                        </span>
                    @else
                        <span class="small" style="color:#94a3b8;">{{ $bq ? $bq->freshnessLabel() : 'Unavailable' }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>

    <!-- Compact Market Category Visual Cards -->
    <div class="row g-2 mb-3">
        @php($categoryCards = [
            ['key' => 'global_equity', 'label' => 'Stock Markets', 'sub' => 'NSE/BSE & US ETFs', 'url' => route('markets.index', ['category' => 'global_equity'])],
            ['key' => 'crypto', 'label' => 'Crypto', 'sub' => 'BTC, ETH, SOL, BNB', 'url' => route('markets.index', ['category' => 'crypto'])],
            ['key' => 'currency', 'label' => 'Forex', 'sub' => 'ECB INR & FX Pairs', 'url' => route('markets.index', ['category' => 'currency'])],
            ['key' => 'commodity', 'label' => 'Gold & Metals', 'sub' => 'Spot Gold & Silver', 'url' => route('markets.index', ['category' => 'commodity'])],
            ['key' => 'agriculture', 'label' => 'Indian Mandis', 'sub' => 'AGMARKNET Daily', 'url' => route('markets.agriculture')],
            ['key' => 'news', 'label' => 'Market News', 'sub' => 'Financial Headlines', 'url' => route('news.index')],
        ])
        @foreach($categoryCards as $cc)
            <div class="col-6 col-sm-4 col-lg-2">
                <a href="{{ $cc['url'] }}" class="card-modern surface-card d-flex align-items-center gap-2 p-2 text-decoration-none h-100">
                    <x-market-category-visual :category="$cc['key']" width="46" height="36" :lazy="false" />
                    <div class="min-w-0">
                        <div class="fw-bold text-truncate" style="font-size:0.78rem;color:var(--gray-900);">{{ $cc['label'] }}</div>
                        <div class="text-muted text-truncate" style="font-size:0.68rem;">{{ $cc['sub'] }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <!-- Category Navigation Pills -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('markets.index', array_merge(request()->except('category'), ['category' => 'all'])) }}"
           class="btn btn-sm {{ $filters['category'] === 'all' ? 'btn-primary-modern' : 'btn-outline-modern' }}">
            All Categories
        </a>
        @foreach(\App\Models\MarketAsset::CATEGORIES as $catKey => $catLabel)
            <a href="{{ route('markets.index', array_merge(request()->except('category'), ['category' => $catKey])) }}"
               class="btn btn-sm {{ $filters['category'] === $catKey ? 'btn-primary-modern' : 'btn-outline-modern' }}">
                {{ $catLabel }}
            </a>
        @endforeach
    </div>

    @if($filters['category'] === 'agriculture')
        <div class="alert alert-success border-0 shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div class="small">
                <i class="fas fa-seedling me-2"></i>
                Looking for state-, district-, mandi-, and variety-level wholesale prices across Punjab, Bihar, Haryana, UP, MP, Maharashtra, Rajasthan & Gujarat?
            </div>
            <a href="{{ route('markets.agriculture') }}" class="btn-primary-modern btn-sm">
                Explore Indian Mandi Directory <i class="fas fa-arrow-right ms-1"></i>
            </a>
        </div>
    @endif

    <!-- Filters -->
    <div class="card-modern surface-card mb-4">
        <div class="card-body-custom">
            <form method="GET" action="{{ route('markets.index') }}" class="row g-2 align-items-end">
                <input type="hidden" name="category" value="{{ $filters['category'] }}">
                <div class="col-lg-4 col-md-6">
                    <label class="form-label small fw-semibold mb-1">Search Symbol, Asset, or Exchange</label>
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ $filters['search'] }}" placeholder="e.g. BTC, USD-INR, Gold, NIFTY...">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label small fw-semibold mb-1">Instrument Type</label>
                    <select name="instrument_type" class="form-select form-select-sm">
                        <option value="all">All Instruments</option>
                        @foreach(\App\Models\MarketAsset::INSTRUMENT_TYPES as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" {{ $filters['instrument_type'] === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label small fw-semibold mb-1">Freshness</label>
                    <select name="freshness" class="form-select form-select-sm">
                        <option value="all">All Freshness States</option>
                        @foreach(\App\Models\ExternalMarketQuote::FRESHNESS_LABELS as $fKey => $fLabel)
                            <option value="{{ $fKey }}" {{ $filters['freshness'] === $fKey ? 'selected' : '' }}>{{ $fLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn-primary-modern btn-sm flex-grow-1">Filter</button>
                    <a href="{{ route('markets.index') }}" class="btn-outline-modern btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Market Quotes Table -->
    <div class="card-modern surface-card mb-4">
        <div class="card-header-custom">
            <h6><i class="fas fa-table me-2 text-primary"></i>Tracked Market Assets ({{ $assets->count() }})</h6>
            <span class="text-muted small">Missing prices or unconfigured key feeds remain honestly marked Unavailable</span>
        </div>
        <div class="table-responsive">
            <table class="table table-modern mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Asset</th>
                        <th>Type</th>
                        <th>Latest Price</th>
                        <th>Change</th>
                        <th>Freshness</th>
                        <th>Source & Updated</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($assets as $asset)
                        @php($q = $asset->latestQuote)
                        @php($canView = $asset->canViewQuoteForUser(auth()->user(), $q))
                        @php($tdStatus = $asset->metadata['twelve_data_status'] ?? null)
                        @php($freshness = $q ? $q->resolvedFreshness() : 'unavailable')
                        @php($provider = $providers->get($q?->provider_key ?? $asset->primary_provider))
                        <tr>
                            <td>
                                <a href="{{ route('markets.show', $asset->symbol) }}" class="fw-bold text-decoration-none" title="{{ $asset->displayTickerLabel() }}">
                                    {{ $asset->instrument_type === 'etf_proxy' ? $asset->shortTickerSymbol() : $asset->symbol }}
                                </a>
                                <div class="small text-muted">{{ $asset->name }}</div>
                                @if($asset->exchange)
                                    <div style="font-size:0.72rem;" class="text-muted">
                                        {{ $asset->exchange }} ({{ $asset->currency }})
                                        @if($asset->instrument_type === 'etf_proxy' && strtoupper((string) $asset->provider_symbol) === 'QQQ')
                                            &middot; Tracks Nasdaq-100 (not Composite)
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="badge-modern bg-secondary-subtle text-secondary-emphasis">{{ $asset->instrumentTypeLabel() }}</span>
                                <div class="small text-muted mt-1">{{ $asset->categoryLabel() }}</div>
                            </td>
                            <td>
                                @if(!$canView)
                                    <span class="text-muted fw-semibold">—</span>
                                    <div style="font-size:0.72rem;" class="text-muted">{{ $asset->quoteAccessMessage(auth()->user(), $q) }}</div>
                                @elseif($q && $q->price !== null)
                                    <span class="fw-bold">{{ $asset->formatPrice($q->price) }}</span>
                                    @if($asset->unit)
                                        <div style="font-size:0.72rem;" class="text-muted">per {{ $asset->unit }}</div>
                                    @endif
                                @else
                                    <span class="text-muted fw-semibold">—</span>
                                    <div style="font-size:0.72rem;" class="text-muted">
                                        @if($tdStatus === 'plan_restricted')
                                            Plan restricted (paid tier)
                                        @elseif($provider && !$provider->isConfigured())
                                            API key unconfigured
                                        @else
                                            {{ $asset->metadata['status_note'] ?? 'No live observation' }}
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if($canView && $q && $q->percentage_change !== null)
                                    @php($isUp = $q->percentage_change >= 0)
                                    <span class="fw-semibold {{ $isUp ? 'text-success' : 'text-danger' }}">
                                        <i class="fas {{ $isUp ? 'fa-caret-up' : 'fa-caret-down' }} me-1"></i>
                                        {{ $isUp ? '+' : '' }}{{ number_format($q->percentage_change, 2) }}%
                                    </span>
                                    @if($q->absolute_change !== null)
                                        <div style="font-size:0.74rem;" class="text-muted">
                                            {{ $q->absolute_change >= 0 ? '+' : '' }}{{ number_format($q->absolute_change, $asset->precision) }}
                                        </div>
                                    @endif
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                            <td>
                                @if(!$canView)
                                    <span class="badge-modern badge-pending">{{ auth()->check() ? 'Restricted' : 'Unavailable' }}</span>
                                @elseif($tdStatus === 'plan_restricted' && (!$q || $q->price === null))
                                    <span class="badge-modern badge-pending">Plan Restricted</span>
                                @else
                                    <span class="badge-modern {{ $q ? $q->freshnessBadgeClass() : 'badge-rejected' }}">
                                        {{ $q ? $q->freshnessLabel() : 'Unavailable' }}
                                    </span>
                                    @if($q?->market_status)
                                        <div style="font-size:0.72rem;" class="text-muted mt-1">{{ $q->market_status }}</div>
                                    @endif
                                @endif
                            </td>
                            <td>
                                <div class="small fw-semibold">
                                    @if($provider?->attribution_text)
                                        @include('components.provider-attribution', ['provider' => $provider])
                                    @else
                                        {{ $q?->source_name ?? ($provider?->name ?? $asset->primary_provider) }}
                                    @endif
                                </div>
                                <div style="font-size:0.72rem;" class="text-muted">
                                    @if($canView && $q?->provider_timestamp)
                                        Feed: {{ $q->provider_timestamp->diffForHumans() }}
                                    @elseif($canView && $q?->retrieved_at)
                                        Checked: {{ $q->retrieved_at->diffForHumans() }}
                                    @else
                                        {{ $canView ? 'Awaiting sync' : 'Public display restricted' }}
                                    @endif
                                </div>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    @auth
                                        <form method="POST" action="{{ route('watchlist.toggle', $asset) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm {{ in_array($asset->id, $watchlistIds, true) ? 'btn-warning' : 'btn-outline-modern' }}"
                                                    title="{{ in_array($asset->id, $watchlistIds, true) ? 'Remove from Watchlist' : 'Add to Watchlist' }}">
                                                <i class="fas fa-star"></i>
                                            </button>
                                        </form>
                                    @endauth
                                    <a href="{{ route('markets.show', $asset->symbol) }}" class="btn btn-sm btn-outline-modern">
                                        <i class="fas fa-chart-area me-1"></i> Details
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                No market assets matched your filters. <a href="{{ route('markets.index') }}">Clear filters</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Top Gainers / Top Losers + Comparable Asset Performance -->
    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="row g-3">
                <div class="col-12">
                    <div class="card-modern surface-card">
                        <div class="card-header-custom">
                            <h6><i class="fas fa-arrow-trend-up text-success me-2"></i>Top Gainers</h6>
                        </div>
                        <div class="card-body-custom p-0">
                            @forelse($topGainers as $gainer)
                                <a href="{{ route('markets.show', $gainer->symbol) }}" class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom text-decoration-none">
                                    <div>
                                        <strong class="d-block" title="{{ $gainer->displayTickerLabel() }}">{{ $gainer->shortTickerSymbol() }}</strong>
                                        <small class="text-muted">{{ $gainer->name }}</small>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-semibold">{{ $gainer->formatPrice($gainer->latestQuote?->price) }}</div>
                                        <small class="text-success fw-bold">+{{ number_format($gainer->latestQuote->percentage_change, 2) }}%</small>
                                    </div>
                                </a>
                            @empty
                                <p class="text-muted small p-3 mb-0">No percentage gainers available yet.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="card-modern surface-card">
                        <div class="card-header-custom">
                            <h6><i class="fas fa-arrow-trend-down text-danger me-2"></i>Top Losers</h6>
                        </div>
                        <div class="card-body-custom p-0">
                            @forelse($topLosers as $loser)
                                <a href="{{ route('markets.show', $loser->symbol) }}" class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom text-decoration-none">
                                    <div>
                                        <strong class="d-block" title="{{ $loser->displayTickerLabel() }}">{{ $loser->shortTickerSymbol() }}</strong>
                                        <small class="text-muted">{{ $loser->name }}</small>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-semibold">{{ $loser->formatPrice($loser->latestQuote?->price) }}</div>
                                        <small class="text-danger fw-bold">{{ number_format($loser->latestQuote->percentage_change, 2) }}%</small>
                                    </div>
                                </a>
                            @empty
                                <p class="text-muted small p-3 mb-0">No percentage losers available yet.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card-modern surface-card h-100">
                <div class="card-header-custom">
                    <h6><i class="fas fa-chart-line text-primary me-2"></i>Comparable Performance (% Change)</h6>
                    <select id="compareRangeSelect" class="form-select form-select-sm" style="width:auto;" aria-label="Comparison Range">
                        <option value="7d">Last 7 Days</option>
                        <option value="30d" selected>Last 30 Days</option>
                        <option value="90d">Last 90 Days</option>
                    </select>
                </div>
                <div class="card-body-custom">
                    <div id="compareChartLoading" class="text-muted small mb-2">Loading historical comparison...</div>
                    <div id="compareChartEmpty" class="text-muted small d-none">
                        Historical series comparison is currently unavailable for the selected assets.
                    </div>
                    <div style="position:relative;height:270px;">
                        <canvas id="comparePerformanceChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Latest News Preview -->
    @if($recentNews->isNotEmpty())
        <div class="card-modern surface-card mb-4">
            <div class="card-header-custom">
                <h6><i class="fas fa-newspaper text-primary me-2"></i>Recent Market Headlines</h6>
                <a href="{{ route('news.index') }}" class="btn-outline-modern btn-sm">All News</a>
            </div>
            <div class="card-body-custom">
                <div class="row g-3">
                    @foreach($recentNews as $article)
                        <div class="col-md-6">
                            <div class="p-3 border rounded h-100 surface-subtle">
                                <div class="d-flex justify-content-between align-items-center small text-muted mb-1">
                                    <span class="fw-semibold">{{ $article->publisher }}</span>
                                    <span>{{ $article->published_at?->diffForHumans() ?? 'Recently indexed' }}</span>
                                </div>
                                <a href="{{ $article->url }}" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none d-block mb-1">
                                    {{ $article->title }} <i class="fas fa-external-link-alt ms-1" style="font-size:0.7rem;"></i>
                                </a>
                                @if($article->summary)
                                    <p class="small text-muted mb-0">{{ \Illuminate\Support\Str::limit(html_entity_decode($article->summary ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'), 140) }}</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <!-- Informational Disclaimer -->
    <div class="alert alert-light surface-card market-disclaimer mb-0">
        <i class="fas fa-info-circle text-primary me-2"></i>
        <strong>Market Data Disclaimer:</strong> External market quotes, exchange rates, commodity spot observations, and headlines may be delayed or end-of-day depending on source licensing and refresh intervals. Content is provided strictly for informational and analytical research, not personalized investment or trading advice.
    </div>
</div>
@endsection

@push('scripts')
<script nonce="@cspNonce">
document.addEventListener('DOMContentLoaded', function () {
    // 1. Lightweight Ticker Polling (reads backend cache every 60s)
    const pollStatusEl = document.getElementById('tickerPollStatus');
    const tickerEl = document.getElementById('liveTickerContainer');

    function safeRelativeOrHttpUrl(rawUrl) {
        if (typeof rawUrl !== 'string' || rawUrl === '') return '#';
        if (rawUrl.startsWith('/') && !rawUrl.startsWith('//')) return rawUrl;
        try {
            const parsed = new URL(rawUrl, window.location.origin);
            return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? parsed.href : '#';
        } catch (e) {
            return '#';
        }
    }

    async function refreshTicker() {
        if (document.hidden || !tickerEl) return;
        try {
            const res = await fetch('{{ route('markets.ticker-data') }}', { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const json = await res.json();
            const benchmarks = (json.items || []).filter(i => i.price !== null).slice(0, 8);
            if (benchmarks.length > 0) {
                const nodes = benchmarks.map(item => {
                    const link = document.createElement('a');
                    link.href = safeRelativeOrHttpUrl(item.url);
                    link.title = String(item.ticker_title || item.name || '');
                    link.className = 'text-decoration-none d-inline-flex align-items-center gap-2 px-2 py-1 rounded';
                    link.style.background = 'rgba(255,255,255,0.08)';
                    link.style.color = '#f8fafc';

                    const symSpan = document.createElement('span');
                    symSpan.className = 'fw-bold small';
                    symSpan.textContent = String(item.display_symbol || item.symbol || '');

                    const priceSpan = document.createElement('span');
                    priceSpan.className = 'small';
                    priceSpan.textContent = String(item.formatted_price || '—');

                    const deltaSpan = document.createElement('span');
                    const pct = item.percentage_change;
                    if (pct !== null && pct !== undefined && !Number.isNaN(Number(pct))) {
                        const numPct = Number(pct);
                        deltaSpan.className = 'small fw-semibold';
                        deltaSpan.style.color = numPct >= 0 ? '#34d399' : '#f87171';
                        deltaSpan.textContent = `${numPct >= 0 ? '+' : ''}${numPct.toFixed(2)}%`;
                    } else {
                        deltaSpan.className = 'small';
                        deltaSpan.style.color = '#94a3b8';
                        deltaSpan.textContent = String(item.freshness_label || 'Unavailable');
                    }

                    link.append(symSpan, priceSpan, deltaSpan);
                    return link;
                });
                tickerEl.replaceChildren(...nodes);
            }
            if (pollStatusEl) {
                pollStatusEl.textContent = 'Synced from cache at ' + new Date().toLocaleTimeString();
            }
        } catch (err) {
            if (pollStatusEl) {
                pollStatusEl.textContent = 'Cached view (live poll paused)';
            }
        }
    }

    setInterval(refreshTicker, 60000);

    // 2. Comparable Asset Performance Chart
    const ctx = document.getElementById('comparePerformanceChart');
    const rangeSelect = document.getElementById('compareRangeSelect');
    const loadingEl = document.getElementById('compareChartLoading');
    const emptyEl = document.getElementById('compareChartEmpty');
    @php($defaultSymbolsCsv = implode(',', $comparableDefault ?: ['BTC-USD', 'ETH-USD', 'USD-INR']))
    const defaultSymbols = @json($defaultSymbolsCsv);
    let compareChart = null;
    const palette = ['#0d9488', '#f97316', '#3b82f6', '#a855f7'];

    async function loadCompareChart(range) {
        if (!ctx || typeof Chart === 'undefined') return;
        loadingEl?.classList.remove('d-none');
        emptyEl?.classList.add('d-none');
        try {
            const url = `{{ route('markets.compare-data') }}?symbols=${encodeURIComponent(defaultSymbols)}&range=${encodeURIComponent(range)}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const json = await res.json();
            loadingEl?.classList.add('d-none');

            if (!json.labels || json.labels.length === 0 || !json.datasets || json.datasets.length === 0) {
                emptyEl?.classList.remove('d-none');
                if (compareChart) compareChart.destroy();
                return;
            }

            const datasets = json.datasets.map((ds, idx) => ({
                label: ds.display_symbol || ds.symbol,
                data: ds.data,
                borderColor: palette[idx % palette.length],
                backgroundColor: 'transparent',
                tension: 0.25,
                spanGaps: true,
                borderWidth: 2,
                pointRadius: 2,
            }));

            if (compareChart) compareChart.destroy();
            const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            const tickCol = isDark ? '#cbd5e1' : '#524b40';
            const gridCol = isDark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(17, 24, 39, 0.07)';
            compareChart = new Chart(ctx, {
                type: 'line',
                data: { labels: json.labels, datasets },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'top', labels: { color: tickCol } },
                        tooltip: {
                            callbacks: {
                                label: c => `${c.dataset.label}: ${c.parsed.y !== null ? c.parsed.y + '%' : '—'}`
                            }
                        }
                    },
                    scales: {
                        x: { ticks: { color: tickCol }, grid: { color: gridCol } },
                        y: {
                            ticks: { color: tickCol, callback: val => val + '%' },
                            grid: { color: gridCol }
                        }
                    }
                }
            });
        } catch (err) {
            loadingEl?.classList.add('d-none');
            emptyEl?.classList.remove('d-none');
        }
    }

    if (rangeSelect) {
        rangeSelect.addEventListener('change', () => loadCompareChart(rangeSelect.value));
    }
    loadCompareChart(rangeSelect?.value || '30d');
});
</script>
@endpush
