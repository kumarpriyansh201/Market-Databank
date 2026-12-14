@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', $asset->symbol . ' - ' . $asset->name . ' - Market Databank')

@push('styles')
    @include('markets.partials._styles')
@endpush

@section('content')
<div class="{{ auth()->check() ? '' : 'container py-4' }}">
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb mb-0 small">
            <li class="breadcrumb-item"><a href="{{ route('markets.index') }}">Live Markets</a></li>
            <li class="breadcrumb-item active">{{ $asset->symbol }}</li>
        </ol>
    </nav>

    <!-- Header & Primary Actions -->
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h1 class="h3 fw-bold mb-0">{{ $asset->displayTickerLabel() }}</h1>
                <span class="badge-modern bg-secondary-subtle text-secondary-emphasis">{{ $asset->instrumentTypeLabel() }}</span>
                <span class="badge-modern {{ $quote ? $quote->freshnessBadgeClass() : 'badge-rejected' }}">
                    {{ $quote ? $quote->freshnessLabel() : 'Unavailable' }}
                </span>
            </div>
            <p class="text-muted small mt-1 mb-0">
                {{ $asset->categoryLabel() }}
                @if($asset->exchange) · {{ $asset->exchange }} @endif
                · Currency: {{ $asset->currency }}
                @if($asset->unit) · Unit: {{ $asset->unit }} @endif
                @if(!empty($asset->metadata['direct_index_note']))
                    <span class="d-block text-info-emphasis mt-1"><i class="fas fa-info-circle me-1"></i>{{ $asset->metadata['direct_index_note'] }}</span>
                @endif
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            @auth
                <form method="POST" action="{{ route('watchlist.toggle', $asset) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn {{ $inWatchlist ? 'btn-warning' : 'btn-outline-modern' }} btn-sm">
                        <i class="fas fa-star me-1"></i> {{ $inWatchlist ? 'In Watchlist' : 'Add to Watchlist' }}
                    </button>
                </form>
                <a href="{{ route('alerts.index') }}" class="btn btn-outline-modern btn-sm">
                    <i class="fas fa-bell me-1"></i> Manage All Alerts
                </a>
            @else
                <button type="button" class="btn-primary-modern btn-sm" data-bs-toggle="modal" data-bs-target="#loginModal">
                    <i class="fas fa-star me-1"></i> Sign in for Watchlist & Alerts
                </button>
            @endauth
        </div>
    </div>

    <!-- Quote Metrics Row -->
    <div class="row g-3 mb-4">
        <div class="col-md-5">
            <div class="card-modern surface-card h-100">
                <div class="card-body-custom">
                    <div class="small text-muted text-uppercase fw-semibold mb-1">Latest Observed Price</div>
                    @if(!$canViewQuote)
                        <div class="h5 text-warning fw-bold mb-1">
                            {{ auth()->check() ? 'License Restricted in Production' : 'Authenticated Evaluation Only' }}
                        </div>
                        <p class="small text-muted mb-2">
                            Provider licensing ({{ $provider?->name ?? 'free-tier API terms' }}) prohibits public display and multi-user redistribution.
                            {{ auth()->check() ? 'Production evaluation requires an authorized commercial data license.' : 'Sign in only for local development/personal evaluation where permitted.' }}
                        </p>
                    @elseif($quote && $quote->price !== null)
                        <div class="display-6 fw-bold mb-1">{{ $asset->formatPrice($quote->price) }}</div>
                        @if($quote->percentage_change !== null)
                            @php($isUp = $quote->percentage_change >= 0)
                            <div class="fw-semibold {{ $isUp ? 'text-success' : 'text-danger' }}">
                                <i class="fas {{ $isUp ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down' }} me-1"></i>
                                {{ $quote->absolute_change !== null ? (($quote->absolute_change >= 0 ? '+' : '') . number_format($quote->absolute_change, $asset->precision) . ' ') : '' }}
                                ({{ $isUp ? '+' : '' }}{{ number_format($quote->percentage_change, 2) }}%)
                            </div>
                        @else
                            <div class="small text-muted">24h change not reported by spot endpoint</div>
                        @endif
                    @else
                        <div class="h4 text-muted fw-bold mb-1">
                            {{ ($asset->metadata['twelve_data_status'] ?? null) === 'plan_restricted' ? 'Plan Restricted' : 'Unavailable' }}
                        </div>
                        <p class="small text-muted mb-0">
                            @if(!empty($asset->metadata['status_note']))
                                {{ $asset->metadata['status_note'] }}
                            @elseif($provider && !$provider->isConfigured())
                                Requires <code>{{ $provider->metadata['key_env'] ?? 'API key' }}</code> in <code>.env</code> to sync live/delayed observations.
                            @else
                                No valid observation has been synchronized for this asset yet.
                            @endif
                        </p>
                    @endif

                    <hr class="my-3">
                    <div class="small text-muted">
                        <div><strong>Source:</strong>
                            @if($provider?->attribution_text)
                                @include('components.provider-attribution', ['provider' => $provider])
                            @else
                                {{ $quote?->source_name ?? ($provider?->name ?? $asset->primary_provider) }}
                            @endif
                        </div>
                        <div><strong>Provider Timestamp:</strong> {{ $quote?->provider_timestamp ? $quote->provider_timestamp->format('M d, Y H:i:s T') : '—' }}</div>
                        <div><strong>Retrieved At:</strong> {{ $quote?->retrieved_at ? $quote->retrieved_at->format('M d, Y H:i:s T') : '—' }}</div>
                        <div><strong>Market Status:</strong> {{ $quote?->market_status ?? '—' }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-7">
            <div class="card-modern surface-card h-100">
                <div class="card-header-custom">
                    <h6><i class="fas fa-sliders-h text-primary me-2"></i>Session & Summary Fields</h6>
                    @if($provider)
                        <span class="small text-muted">@include('components.provider-attribution', ['provider' => $provider])</span>
                    @endif
                </div>
                <div class="card-body-custom">
                    <div class="row g-3">
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border surface-subtle">
                                <div class="small text-muted">Open</div>
                                <div class="fw-bold">{{ $asset->formatPrice($quote?->open_price) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border surface-subtle">
                                <div class="small text-muted">High</div>
                                <div class="fw-bold">{{ $asset->formatPrice($quote?->high_price) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border surface-subtle">
                                <div class="small text-muted">Low</div>
                                <div class="fw-bold">{{ $asset->formatPrice($quote?->low_price) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border surface-subtle">
                                <div class="small text-muted">Previous Close</div>
                                <div class="fw-bold">{{ $asset->formatPrice($quote?->previous_close) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border surface-subtle">
                                <div class="small text-muted">Volume</div>
                                <div class="fw-bold">{{ $quote?->volume !== null ? number_format($quote->volume, 2) : '—' }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <div class="p-2 rounded border surface-subtle">
                                <div class="small text-muted">Export License</div>
                                <div class="fw-bold {{ $exportPermitted ? 'text-success' : 'text-muted' }}">
                                    {{ $exportPermitted ? 'Permitted' : 'Restricted' }}
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($summaryStats)
                        <div class="mt-3 p-2 rounded border surface-subtle d-flex flex-wrap gap-3 justify-content-between small">
                            <span><strong>Range ({{ strtoupper($selectedRange) }}):</strong> {{ $summaryStats['first_date'] }} – {{ $summaryStats['last_date'] }}</span>
                            <span><strong>Period High:</strong> {{ $asset->formatPrice($summaryStats['high']) }}</span>
                            <span><strong>Period Low:</strong> {{ $asset->formatPrice($summaryStats['low']) }}</span>
                            @if($summaryStats['change_pct'] !== null)
                                <span class="fw-bold {{ $summaryStats['change_pct'] >= 0 ? 'text-success' : 'text-danger' }}">
                                    {{ $summaryStats['change_pct'] >= 0 ? '+' : '' }}{{ $summaryStats['change_pct'] }}%
                                </span>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Historical Price Chart -->
    <div class="card-modern surface-card mb-4">
        <div class="card-header-custom">
            <h6><i class="fas fa-chart-area text-primary me-2"></i>Historical Price Series</h6>
            @if($supportedRanges !== [])
                <div class="btn-group btn-group-sm" role="group" aria-label="Timeframe Selector">
                    @foreach($supportedRanges as $rng)
                        <button type="button"
                                class="btn range-btn {{ $selectedRange === $rng ? 'btn-primary-modern' : 'btn-outline-modern' }}"
                                data-range="{{ $rng }}">
                            {{ strtoupper($rng) }}
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="card-body-custom">
            @if(!$canViewQuote)
                <div class="text-center py-4 text-muted">
                    <i class="fas fa-lock fa-2x mb-2 opacity-50"></i>
                    <p class="mb-0">
                        Historical charts for <strong>{{ $asset->symbol }}</strong> are restricted under {{ $provider?->name ?? 'provider' }} licensing terms (public or production redistribution prohibited).
                    </p>
                </div>
            @elseif($supportedRanges === [])
                <div class="text-center py-4 text-muted">
                    <i class="fas fa-info-circle fa-2x mb-2 opacity-50"></i>
                    <p class="mb-0">
                        Historical time-series charts are not exposed for <strong>{{ $asset->symbol }}</strong>
                        under the current keyless/unconfigured provider ({{ $asset->primary_provider }}).
                        We do not generate synthetic historical points.
                    </p>
                </div>
            @else
                <div id="assetChartLoading" class="small text-muted d-none mb-2">Loading series...</div>
                <div id="assetChartEmpty" class="small text-muted {{ $historyPoints === [] ? '' : 'd-none' }}">
                    No historical observations returned for this window.
                </div>
                <div style="position:relative;height:320px;">
                    <canvas id="assetHistoryChart"></canvas>
                </div>
            @endif
        </div>
    </div>

    <!-- Dataset Export / Generation + Price Alert Tools -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card-modern surface-card h-100">
                <div class="card-header-custom">
                    <h6><i class="fas fa-file-export text-primary me-2"></i>Historical Dataset Generation & Export</h6>
                </div>
                <div class="card-body-custom">
                    @if($exportPermitted)
                        <p class="small text-muted">
                            Source terms for <strong>{{ $provider?->name ?? $asset->primary_provider }}</strong> explicitly permit storage and redistribution with attribution.
                        </p>
                        @auth
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <a href="{{ route('markets.export', ['symbol' => $asset->symbol, 'format' => 'csv', 'range' => $selectedRange ?? '30d']) }}" class="btn-primary-modern btn-sm">
                                    <i class="fas fa-file-csv me-1"></i> Export CSV
                                </a>
                                <a href="{{ route('markets.export', ['symbol' => $asset->symbol, 'format' => 'xlsx', 'range' => $selectedRange ?? '30d']) }}" class="btn-outline-modern btn-sm">
                                    <i class="fas fa-file-excel me-1"></i> Export XLSX
                                </a>
                            </div>

                            @if(auth()->user()->isAdmin() || auth()->user()->isContributor())
                                <hr>
                                <h6 class="small fw-bold mb-2">Save Snapshot into Market Databank</h6>
                                <form method="POST" action="{{ route('markets.save-dataset', $asset->symbol) }}" class="row g-2">
                                    @csrf
                                    <div class="col-12">
                                        <input type="text" name="title" class="form-control form-control-sm" placeholder="Custom title (optional)">
                                    </div>
                                    <div class="col-md-4">
                                        <select name="category_id" class="form-select form-select-sm" required>
                                            @foreach($categories as $cat)
                                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <select name="product_id" class="form-select form-select-sm" required>
                                            @foreach($products as $prod)
                                                <option value="{{ $prod->id }}">{{ $prod->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <select name="location_id" class="form-select form-select-sm" required>
                                            @foreach($locations as $loc)
                                                <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <button type="submit" class="btn-outline-modern btn-sm">
                                            <i class="fas fa-database me-1"></i> Save as Generated Dataset
                                        </button>
                                    </div>
                                </form>
                            @endif
                        @else
                            <p class="small text-muted mb-0">Sign in to download CSV/XLSX exports from permitted open-data feeds.</p>
                        @endauth
                    @else
                        <div class="alert alert-light border surface-subtle mb-0 small">
                            <i class="fas fa-lock me-1 text-warning"></i>
                            <strong>Export Disabled by Licensing:</strong>
                            {{ $provider?->metadata['terms_summary'] ?? 'External provider terms restrict bulk export/redistribution on this tier.' }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card-modern surface-card h-100">
                <div class="card-header-custom">
                    <h6><i class="fas fa-bell text-warning me-2"></i>Price Alerts for {{ $asset->symbol }}</h6>
                </div>
                <div class="card-body-custom">
                    @auth
                        <form method="POST" action="{{ route('alerts.store') }}" class="row g-2 mb-3">
                            @csrf
                            <input type="hidden" name="market_asset_id" value="{{ $asset->id }}">
                            <div class="col-sm-4">
                                <select name="condition" class="form-select form-select-sm" required>
                                    <option value="above">Price rises above (&ge;)</option>
                                    <option value="below">Price drops below (&le;)</option>
                                </select>
                            </div>
                            <div class="col-sm-5">
                                <input type="number" step="0.0001" min="0.0001" name="target_price" class="form-control form-control-sm"
                                       value="{{ $quote?->price ? number_format($quote->price, min(4, $asset->precision), '.', '') : '' }}"
                                       placeholder="Target ({{ $asset->currency }})" required>
                            </div>
                            <div class="col-sm-3">
                                <button type="submit" class="btn-primary-modern btn-sm w-100">Create Alert</button>
                            </div>
                        </form>

                        @forelse($userAlerts as $alert)
                            <div class="d-flex justify-content-between align-items-center py-2 border-top small">
                                <div>
                                    <span class="badge {{ $alert->is_active ? 'bg-success' : 'bg-secondary' }} me-1">
                                        {{ $alert->is_active ? 'Active' : 'Paused' }}
                                    </span>
                                    <strong>{{ strtoupper($alert->condition) }} {{ $asset->formatPrice($alert->target_price) }}</strong>
                                    @if($alert->last_triggered_at)
                                        <span class="text-muted ms-1">(Triggered {{ $alert->last_triggered_at->diffForHumans() }})</span>
                                    @endif
                                </div>
                                <div class="d-flex gap-1">
                                    <form method="POST" action="{{ route('alerts.toggle', $alert) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-sm btn-outline-modern">
                                            {{ $alert->is_active ? 'Pause' : 'Resume' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('alerts.destroy', $alert) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <p class="small text-muted mb-0">No alerts configured for {{ $asset->symbol }} yet.</p>
                        @endforelse
                    @else
                        <p class="small text-muted mb-0">Sign in to configure in-app price threshold alerts for {{ $asset->symbol }}.</p>
                    @endauth
                </div>
            </div>
        </div>
    </div>

    <div class="alert alert-light surface-card market-disclaimer mb-0">
        <i class="fas fa-info-circle text-primary me-2"></i>
        <strong>Disclaimer:</strong> External market quotes are informational and may be delayed or end-of-day depending on source licensing. Not personalized financial advice.
    </div>
</div>
@endsection

@push('scripts')
@if($supportedRanges !== [])
<script nonce="@cspNonce">
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('assetHistoryChart');
    const loadingEl = document.getElementById('assetChartLoading');
    const emptyEl = document.getElementById('assetChartEmpty');
    const rangeButtons = document.querySelectorAll('.range-btn');
    let assetChart = null;

    function renderChart(labels, values) {
        if (!canvas || typeof Chart === 'undefined') return;
        if (!labels || labels.length === 0) {
            emptyEl?.classList.remove('d-none');
            if (assetChart) assetChart.destroy();
            return;
        }
        emptyEl?.classList.add('d-none');
        if (assetChart) assetChart.destroy();
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const tickCol = isDark ? '#cbd5e1' : '#524b40';
        const gridCol = isDark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(17, 24, 39, 0.07)';
        assetChart = new Chart(canvas, {
            type: 'line',
            data: {
                labels,
                datasets: [{
                    label: @json($asset->shortTickerSymbol() . ' (' . $asset->currency . ')'),
                    data: values,
                    borderColor: '#0d9488',
                    backgroundColor: 'rgba(13, 148, 136, 0.12)',
                    fill: true,
                    tension: 0.25,
                    borderWidth: 2,
                    pointRadius: 2,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: true, labels: { color: tickCol } } },
                scales: {
                    x: { ticks: { color: tickCol }, grid: { color: gridCol } },
                    y: { ticks: { color: tickCol }, grid: { color: gridCol } }
                }
            }
        });
    }

    const initialPoints = @json($historyPoints);
    renderChart(initialPoints.map(p => p.date), initialPoints.map(p => p.close));

    rangeButtons.forEach(btn => {
        btn.addEventListener('click', async function () {
            const range = this.dataset.range;
            rangeButtons.forEach(b => {
                b.classList.remove('btn-primary-modern');
                b.classList.add('btn-outline-modern');
            });
            this.classList.remove('btn-outline-modern');
            this.classList.add('btn-primary-modern');

            loadingEl?.classList.remove('d-none');
            try {
                const res = await fetch(`{{ route('markets.history', $asset->symbol) }}?range=${encodeURIComponent(range)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const json = await res.json();
                loadingEl?.classList.add('d-none');
                renderChart(json.labels || [], json.data || []);
            } catch (err) {
                loadingEl?.classList.add('d-none');
            }
        });
    });
});
</script>
@endif
@endpush
