@extends('layouts.app')
@section('title', 'Market Analytics')

@section('content')
<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1><i class="fas fa-chart-line me-2"></i> Market Analytics</h1>
        <p>Visualize non-demonstration trends, compare values, and explore market insights.</p>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        @if(!empty($includeDemo))
            <a href="{{ route('analytics') }}" class="btn btn-outline-modern btn-sm">
                <i class="fas fa-filter me-1"></i> Exclude Demo Samples
            </a>
        @else
            <a href="{{ route('analytics', ['include_demo' => 1]) }}" class="btn btn-outline-modern btn-sm">
                <i class="fas fa-flask me-1"></i> Include Demo Samples ({{ $demoExcludedCount ?? 0 }})
            </a>
        @endif
    </div>
</div>

@if(!empty($includeDemo))
    <div class="alert alert-warning py-2 px-3 small mb-4">
        <i class="fas fa-flask me-1"></i>
        <strong>Demonstration Sample Data Included:</strong> Charts currently combine contributor entries with seeded placeholder sample rows.
    </div>
@elseif(($demoExcludedCount ?? 0) > 0)
    <div class="alert alert-info py-2 px-3 small mb-4">
        <i class="fas fa-shield-alt me-1"></i>
        <strong>Provenance Filter Active:</strong> {{ $demoExcludedCount }} seeded demonstration sample rows are excluded by default so analytics reflect only real contributor/external entries.
    </div>
@endif

{{-- Summary Stats --}}
<div class="row g-3 g-lg-4 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="stat-label">Total Data Points</div>
                    <div class="stat-value">{{ $topProducts->sum('count') }}</div>
                </div>
                <div class="stat-icon bg-gradient-primary"><i class="fas fa-database"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="stat-label">Tracked Products</div>
                    <div class="stat-value">{{ $topProducts->count() }}</div>
                </div>
                <div class="stat-icon bg-gradient-info"><i class="fas fa-boxes-stacked"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="stat-label">Avg Demand Level</div>
                    <div class="stat-value">{{ number_format($demandSupply->avg_demand ?? 0, 1) }}</div>
                </div>
                <div class="stat-icon bg-gradient-success"><i class="fas fa-arrow-trend-up"></i></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="stat-label">Avg Supply Level</div>
                    <div class="stat-value">{{ number_format($demandSupply->avg_supply ?? 0, 1) }}</div>
                </div>
                <div class="stat-icon bg-gradient-warning"><i class="fas fa-arrow-trend-down"></i></div>
            </div>
        </div>
    </div>
</div>

{{-- Price Trend Chart --}}
<div class="card-modern mb-4">
    <div class="card-header-modern">
        <div>
            <h5><i class="fas fa-chart-area me-2 text-primary"></i> Price Trends</h5>
            <small id="priceTrendSubtitle" class="text-muted">Loading trend window...</small>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <select id="trendRange" class="form-select form-select-sm" style="min-width: 140px; width: auto;" aria-label="Date range">
                <option value="auto" selected>Auto (Latest)</option>
                <option value="30">Last 30 Days</option>
                <option value="90">Last 90 Days</option>
                <option value="365">Last 365 Days</option>
                <option value="all">All Time</option>
            </select>
            <select id="trendProduct" class="form-select form-select-sm" style="min-width: 150px; width: auto;" aria-label="Filter by product">
                <option value="">All Products</option>
                @foreach($products as $p)
                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                @endforeach
            </select>
            <select id="trendLocation" class="form-select form-select-sm" style="min-width: 150px; width: auto;" aria-label="Filter by location">
                <option value="">All Locations</option>
                @foreach($locations as $l)
                    <option value="{{ $l->id }}">{{ $l->name }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="card-body-modern">
        <div id="priceTrendEmpty" class="text-center py-5 text-muted d-none">
            <i class="fas fa-chart-area fa-2x mb-2 opacity-50"></i>
            <p class="mb-0">No price trend data available for the selected filters and date range.</p>
        </div>
        <div id="priceTrendCanvasWrap" class="chart-container" style="height: 280px;">
            <canvas id="priceTrendChart"></canvas>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    {{-- Category Distribution --}}
    <div class="col-lg-5">
        <div class="card-modern h-100">
            <div class="card-header-modern">
                <h5><i class="fas fa-chart-pie me-2 text-secondary"></i> Category Distribution</h5>
            </div>
            <div class="card-body-modern">
                <div class="chart-container" style="height: 260px;">
                    <canvas id="categoryPieChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    {{-- Top Products --}}
    <div class="col-lg-7">
        <div class="card-modern h-100">
                    <div class="card-header-modern">
                <h5><i class="fas fa-chart-bar me-2 text-primary"></i> Top Products by Avg Value</h5>
            </div>
            <div class="card-body-modern">
                <div class="chart-container" style="height: 260px;">
                    <canvas id="topProductsChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    {{-- Location Prices --}}
    <div class="col-lg-6">
        <div class="card-modern h-100">
            <div class="card-header-modern">
                <h5><i class="fas fa-map-marker-alt me-2 text-warning"></i> Average Value by Location</h5>
            </div>
            <div class="card-body-modern">
                <div class="chart-container" style="height: 250px;">
                    <canvas id="locationChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    {{-- Demand vs Supply --}}
    <div class="col-lg-6">
        <div class="card-modern h-100">
            <div class="card-header-modern">
                <h5><i class="fas fa-balance-scale me-2 text-success"></i> Demand vs Supply</h5>
            </div>
            <div class="card-body-modern">
                <div class="chart-container" style="height: 250px;">
                    <canvas id="demandSupplyChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Data Table --}}
<div class="card-modern">
    <div class="card-body-modern">
        <h5><i class="fas fa-table me-2"></i> Product Statistics</h5>
        <div class="table-responsive">
            <table class="table-modern">
                <thead><tr><th>Product</th><th>Unit</th><th>Data Points</th><th>Average</th></tr></thead>
                <tbody>
                    @foreach($topProducts as $tp)
                        <tr>
                            <td>{{ $tp->product->name ?? '-' }}</td>
                            <td><span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $tp->product->unit ?? 'unspecified' }}</span></td>
                            <td>{{ $tp->count }}</td>
                            <td>
                                @php($u = strtolower((string) ($tp->product->unit ?? '')))
                                @if(in_array($u, ['percent', '%'], true))
                                    {{ number_format($tp->avg_price, 2) }}%
                                @elseif(in_array($u, ['index', 'pts'], true))
                                    {{ number_format($tp->avg_price, 2) }} {{ $u }}
                                @elseif(in_array($u, ['inr', 'rs', 'currency', 'inr/quintal', 'quintal', 'kg', 'ton', 'metric ton'], true))
                                    ₹{{ number_format($tp->avg_price, 2) }}
                                @else
                                    {{ number_format($tp->avg_price, 2) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script nonce="@cspNonce">
const COLORS = ['#0d9488','#f97316','#0ea5e9','#10b981','#f59e0b','#ef4444','#6366f1','#14b8a6','#0284c7','#84cc16'];
const chartInstances = [];
const INCLUDE_DEMO = @json(!empty($includeDemo));

function getChartThemeOptions() {
    const dark = document.documentElement.getAttribute('data-theme') === 'dark';
    return {
        tickColor: dark ? '#cbd5e1' : '#524b40',
        gridColor: dark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(17, 24, 39, 0.07)',
    };
}

function registerChart(instance) {
    if (instance) chartInstances.push(instance);
    return instance;
}

// Observe chart container resizes cleanly so dynamic viewport changes keep canvases sharp
if (typeof ResizeObserver !== 'undefined') {
    const ro = new ResizeObserver(() => {
        chartInstances.forEach(c => { try { c.resize(); } catch (e) {} });
    });
    document.querySelectorAll('.chart-container').forEach(el => ro.observe(el));
}

// ---- Price Trend (AJAX) ----
let trendChart;
function loadPriceTrend() {
    const range = document.getElementById('trendRange').value;
    const productId = document.getElementById('trendProduct').value;
    const locationId = document.getElementById('trendLocation').value;
    const subtitle = document.getElementById('priceTrendSubtitle');
    const emptyBox = document.getElementById('priceTrendEmpty');
    const canvasWrap = document.getElementById('priceTrendCanvasWrap');

    let url = '{{ route("analytics.chart-data") }}?type=price_trend&range=' + encodeURIComponent(range) + '&include_demo=' + (INCLUDE_DEMO ? '1' : '0');
    if (productId) url += '&product_id=' + encodeURIComponent(productId);
    if (locationId) url += '&location_id=' + encodeURIComponent(locationId);

    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(d => {
            if (subtitle) {
                subtitle.textContent = d.range_label ? (d.is_fallback ? 'Showing ' + d.range_label + ' (no entries in last 90 days)' : d.range_label) : '';
            }

            if (trendChart) {
                trendChart.destroy();
                trendChart = null;
            }

            if (!d.labels || d.labels.length === 0) {
                emptyBox.classList.remove('d-none');
                canvasWrap.classList.add('d-none');
                return;
            }

            emptyBox.classList.add('d-none');
            canvasWrap.classList.remove('d-none');
            const theme = getChartThemeOptions();

            trendChart = registerChart(new Chart(document.getElementById('priceTrendChart'), {
                type: 'line',
                data: {
                    labels: d.labels,
                    datasets: [{
                        label: 'Avg Value',
                        data: d.data,
                        borderColor: '#0d9488',
                        backgroundColor: 'rgba(13,148,136,0.12)',
                        fill: true, tension: 0.35
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { ticks: { color: theme.tickColor }, grid: { color: theme.gridColor } },
                        y: { ticks: { color: theme.tickColor }, grid: { color: theme.gridColor } }
                    }
                }
            }));
        });
}
document.getElementById('trendRange').addEventListener('change', loadPriceTrend);
document.getElementById('trendProduct').addEventListener('change', loadPriceTrend);
document.getElementById('trendLocation').addEventListener('change', loadPriceTrend);
loadPriceTrend();

const initTheme = getChartThemeOptions();

// ---- Category Pie ----
registerChart(new Chart(document.getElementById('categoryPieChart'), {
    type: 'doughnut',
    data: {
        labels: @json($categoryDistribution->map(fn($d) => $d->category->name ?? 'Unknown')),
        datasets: [{ data: @json($categoryDistribution->pluck('count')), backgroundColor: COLORS }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { color: initTheme.tickColor } } }
    }
}));

// ---- Top Products Bar ----
registerChart(new Chart(document.getElementById('topProductsChart'), {
    type: 'bar',
    data: {
        labels: @json($topProducts->map(fn($d) => $d->product->name ?? '-')),
        datasets: [{
            label: 'Avg Value',
            data: @json($topProducts->pluck('avg_price')),
            backgroundColor: COLORS
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { color: initTheme.tickColor }, grid: { color: initTheme.gridColor } },
            y: { beginAtZero: true, ticks: { color: initTheme.tickColor }, grid: { color: initTheme.gridColor } }
        }
    }
}));

// ---- Location Prices ----
registerChart(new Chart(document.getElementById('locationChart'), {
    type: 'bar',
    data: {
        labels: @json($locationPrices->map(fn($d) => $d->location->name ?? '-')),
        datasets: [{
            label: 'Avg Value',
            data: @json($locationPrices->pluck('avg_price')),
            backgroundColor: '#0ea5e9'
        }]
    },
    options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { color: initTheme.tickColor }, grid: { color: initTheme.gridColor } },
            y: { ticks: { color: initTheme.tickColor }, grid: { color: initTheme.gridColor } }
        }
    }
}));

// ---- Demand vs Supply (from chartData) ----
fetch('{{ route("analytics.chart-data") }}?type=demand_supply&include_demo=' + (INCLUDE_DEMO ? '1' : '0'), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
    .then(r => r.json())
    .then(d => {
        registerChart(new Chart(document.getElementById('demandSupplyChart'), {
            type: 'bar',
            data: {
                labels: d.labels,
                datasets: [
                    { label: 'Demand', data: d.demand, backgroundColor: '#0d9488' },
                    { label: 'Supply', data: d.supply, backgroundColor: '#10b981' }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { labels: { color: initTheme.tickColor } } },
                scales: {
                    x: { ticks: { color: initTheme.tickColor }, grid: { color: initTheme.gridColor } },
                    y: { beginAtZero: true, max: 5, ticks: { color: initTheme.tickColor }, grid: { color: initTheme.gridColor } }
                }
            }
        }));
    });
</script>
@endpush
