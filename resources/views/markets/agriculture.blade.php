@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', 'Indian Agriculture Mandis (AGMARKNET) - Market Databank')

@push('styles')
    @include('markets.partials._styles')
@endpush

@section('content')
<div class="{{ auth()->check() ? '' : 'container py-4' }}">
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb mb-0 small">
            <li class="breadcrumb-item"><a href="{{ route('markets.index') }}">Live Markets</a></li>
            <li class="breadcrumb-item"><a href="{{ route('markets.index', ['category' => 'agriculture']) }}">Agriculture Benchmarks</a></li>
            <li class="breadcrumb-item active">Indian Mandis (AGMARKNET)</li>
        </ol>
    </nav>

    <!-- Header -->
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div class="page-header mb-0">
            <h1><i class="fas fa-seedling text-success me-2"></i>Indian Agriculture Mandi Prices (AGMARKNET)</h1>
            <p class="text-muted mb-0">
                Daily reported wholesale commodity quotations from Open Government Data India (Resource <code>9ef84268-d588-465a-a308-a864a43d0070</code>).
                <span class="badge-modern badge-pending ms-1">Daily EOD · Not Real-Time</span>
                <span class="badge-modern badge-approved ms-1">INR / Quintal (100 kg)</span>
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('markets.index', ['category' => 'agriculture']) }}" class="btn-outline-modern btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Agriculture Benchmarks
            </a>
            @if($exportPermitted && $summary['total_records'] > 0)
                @auth
                    <a href="{{ route('markets.agriculture.export', array_merge(['format' => 'csv'], request()->query())) }}" class="btn-outline-modern btn-sm">
                        <i class="fas fa-file-csv me-1 text-success"></i> Export CSV
                    </a>
                    <a href="{{ route('markets.agriculture.export', array_merge(['format' => 'xlsx'], request()->query())) }}" class="btn-primary-modern btn-sm">
                        <i class="fas fa-file-excel me-1"></i> Export XLSX
                    </a>
                @else
                    <button type="button" class="btn-outline-modern btn-sm" data-bs-toggle="modal" data-bs-target="#loginModal">
                        <i class="fas fa-download me-1"></i> Sign in to Export CSV/XLSX
                    </button>
                @endauth
            @endif
        </div>
    </div>

    <!-- Compact Atmospheric Mandi Banner -->
    <div class="position-relative rounded-4 overflow-hidden mb-3 shadow-sm" style="height: 112px; background: #0f172a;">
        <img src="{{ asset('images/market-databank/banner-agriculture-mandi.webp') }}"
             alt="Golden wheat grain sacks at an Indian agricultural wholesale market"
             width="1280"
             height="440"
             fetchpriority="high"
             decoding="async"
             class="w-100 h-100"
             style="object-fit: cover; object-position: center 55%; opacity: 0.72;">
        <div class="position-absolute inset-0 d-flex align-items-end p-3" style="inset:0;background:linear-gradient(90deg, rgba(15,23,42,0.86) 0%, rgba(15,23,42,0.45) 60%, rgba(15,23,42,0.2) 100%);">
            <div class="text-white">
                <div class="small fw-bold text-uppercase" style="color:#5eead4;letter-spacing:0.6px;">AGMARKNET India Wholesale Directory</div>
                <div class="small opacity-90 d-none d-sm-block">State, district, mandi &amp; variety benchmarks standardized in INR per Quintal (100 kg).</div>
            </div>
        </div>
    </div>

    <!-- Priority State Quick Chips -->
    <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
        <span class="small fw-semibold text-muted me-1">Priority States:</span>
        <a href="{{ route('markets.agriculture', array_merge(request()->except(['state', 'district', 'market', 'page']), ['state' => 'all'])) }}"
           class="btn btn-sm {{ $filters['state'] === 'all' ? 'btn-primary-modern' : 'btn-outline-modern' }}">
            All States
        </a>
        @foreach($priorityStates as $pState)
            <a href="{{ route('markets.agriculture', array_merge(request()->except(['state', 'district', 'market', 'page']), ['state' => $pState])) }}"
               class="btn btn-sm {{ $filters['state'] === $pState ? 'btn-primary-modern' : 'btn-outline-modern' }}">
                {{ $pState }}
            </a>
        @endforeach
    </div>

    @if(!$canViewMandi)
        <div class="alert alert-warning border-0 shadow-sm mb-4">
            <i class="fas fa-exclamation-triangle me-2"></i>
            AGMARKNET mandi feed is currently disabled by administrator configuration or license settings.
        </div>
    @else
        <!-- Summary Metrics Cards (Context-Aware: Avoids meaningless cross-commodity averages when Commodity = All) -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card-modern surface-card h-100">
                    <div class="card-body-custom d-flex flex-column justify-content-between h-100">
                        <div class="small text-muted fw-semibold">Matching Records</div>
                        <div class="h4 fw-bold mb-1 mt-1">{{ number_format($summary['total_records']) }}</div>
                        <div style="font-size:0.74rem;" class="text-muted">{{ number_format($summary['distinct_states']) }} states covered</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card-modern surface-card h-100">
                    <div class="card-body-custom d-flex flex-column justify-content-between h-100">
                        <div class="small text-muted fw-semibold">Mandis &amp; Districts</div>
                        <div class="h4 fw-bold mb-1 mt-1">{{ number_format($summary['distinct_mandis']) }}</div>
                        <div style="font-size:0.74rem;" class="text-muted">{{ number_format($summary['distinct_districts']) }} districts</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card-modern surface-card h-100">
                    <div class="card-body-custom d-flex flex-column justify-content-between h-100">
                        <div class="small text-muted fw-semibold">Commodities</div>
                        <div class="h4 fw-bold mb-1 mt-1">{{ number_format($summary['distinct_commodities']) }}</div>
                        <div style="font-size:0.74rem;" class="text-muted">{{ number_format($summary['distinct_varieties']) }} varieties</div>
                    </div>
                </div>
            </div>
            @if($summary['has_commodity_filter'])
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card-modern surface-card h-100">
                        <div class="card-body-custom d-flex flex-column justify-content-between h-100">
                            <div class="small text-muted fw-semibold">Avg Modal ({{ $filters['commodity'] }})</div>
                            <div class="h5 fw-bold text-primary mb-1 mt-1">{{ $summary['avg_modal'] !== null ? '₹' . number_format($summary['avg_modal'], 2) : 'Unavailable' }}</div>
                            <div style="font-size:0.74rem;" class="text-muted">INR / Quintal (100 kg)</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card-modern surface-card h-100">
                        <div class="card-body-custom d-flex flex-column justify-content-between h-100">
                            <div class="small text-muted fw-semibold">Commodity Min – Max</div>
                            <div class="fw-bold mb-1 mt-1" style="font-size:0.95rem;">
                                {{ $summary['min_price'] !== null ? '₹' . number_format($summary['min_price'], 0) : '—' }} – {{ $summary['max_price'] !== null ? '₹' . number_format($summary['max_price'], 0) : '—' }}
                            </div>
                            <div style="font-size:0.74rem;" class="text-muted">INR / Quintal spread</div>
                        </div>
                    </div>
                </div>
            @else
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card-modern surface-card h-100">
                        <div class="card-body-custom d-flex flex-column justify-content-between h-100">
                            <div class="small text-muted fw-semibold">Price Benchmarks</div>
                            <div class="fw-bold text-primary mb-1 mt-1" style="font-size:0.95rem;">Select Commodity</div>
                            <div style="font-size:0.74rem;" class="text-muted">Avoids mixing grains &amp; spices</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card-modern surface-card h-100">
                        <div class="card-body-custom d-flex flex-column justify-content-between h-100">
                            <div class="small text-muted fw-semibold">Upstream Outliers</div>
                            <div class="h4 fw-bold mb-1 mt-1 {{ $summary['anomalous_low_count'] > 0 ? 'text-warning' : '' }}">{{ number_format($summary['anomalous_low_count']) }}</div>
                            <div style="font-size:0.74rem;" class="text-muted">Quotes &lt; ₹100/qtl flagged</div>
                        </div>
                    </div>
                </div>
            @endif
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card-modern surface-card h-100">
                    <div class="card-body-custom d-flex flex-column justify-content-between h-100">
                        <div class="small text-muted fw-semibold">Latest Arrival Date</div>
                        <div class="h6 fw-bold mb-1 mt-1">{{ $summary['latest_arrival'] ? \Carbon\Carbon::parse($summary['latest_arrival'])->format('M d, Y') : 'Unavailable' }}</div>
                        <div style="font-size:0.74rem;" class="text-muted">Synced {{ $provider?->last_synced_at?->diffForHumans() ?? 'Not yet' }}</div>
                    </div>
                </div>
            </div>
        </div>

        @if($summary['total_records'] > 0 && (!$summary['has_commodity_filter'] || $summary['distinct_varieties'] > 1 || $summary['distinct_mandis'] > 1 || $summary['anomalous_low_count'] > 0))
            <div class="alert alert-info border-0 shadow-sm small mb-4">
                <i class="fas fa-balance-scale me-2"></i>
                <strong>Comparison &amp; Data Quality Guidance:</strong> All AGMARKNET wholesale quotes are reported in <strong>INR per Quintal (100 kg)</strong> as Daily End-of-Day snapshots.
                @if(!$summary['has_commodity_filter'])
                    Cross-commodity average prices are intentionally omitted until you select a specific <strong>Commodity</strong> and <strong>Variety</strong>.
                @endif
                @if($summary['anomalous_low_count'] > 0)
                    <strong>{{ number_format($summary['anomalous_low_count']) }}</strong> upstream record(s) report values below ₹100/quintal (possible per-kg or placeholder APMC portal entries); original source figures are preserved unmodified and flagged below.
                @endif
            </div>
        @endif

        <!-- Filters Card -->
        <div class="card-modern surface-card mb-4">
            <div class="card-header-custom">
                <h6><i class="fas fa-sliders-h text-primary me-2"></i>Filter Mandi Observations</h6>
                <span class="small text-muted">Narrow by state, district, mandi, commodity, variety, or arrival date</span>
            </div>
            <div class="card-body-custom">
                <form method="GET" action="{{ route('markets.agriculture') }}" class="row g-3 align-items-end form-modern">
                    <div class="col-12 col-md-6 col-xl-3">
                        <label class="form-label small fw-semibold mb-1" for="mandiSearch">Search Commodity, Variety, or Mandi</label>
                        <input id="mandiSearch" type="text" name="search" class="form-control form-control-sm" value="{{ $filters['search'] }}" placeholder="e.g. Wheat, Paddy, Ludhiana, Onion...">
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="form-label small fw-semibold mb-1" for="mandiState">State</label>
                        <select id="mandiState" name="state" class="form-select form-select-sm">
                            <option value="all">All States</option>
                            @foreach($filterOptions['states'] as $st)
                                <option value="{{ $st }}" {{ $filters['state'] === $st ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="form-label small fw-semibold mb-1" for="mandiDistrict">District</label>
                        <select id="mandiDistrict" name="district" class="form-select form-select-sm">
                            <option value="all">All Districts</option>
                            @foreach($filterOptions['districts'] as $dist)
                                <option value="{{ $dist }}" {{ $filters['district'] === $dist ? 'selected' : '' }}>{{ $dist }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl-3">
                        <label class="form-label small fw-semibold mb-1" for="mandiMarket">Mandi / Market</label>
                        <select id="mandiMarket" name="market" class="form-select form-select-sm">
                            <option value="all">All Mandis</option>
                            @foreach($filterOptions['markets'] as $mkt)
                                <option value="{{ $mkt }}" {{ $filters['market'] === $mkt ? 'selected' : '' }}>{{ $mkt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="form-label small fw-semibold mb-1" for="mandiCommodity">Commodity</label>
                        <select id="mandiCommodity" name="commodity" class="form-select form-select-sm">
                            <option value="all">All Commodities</option>
                            @foreach($filterOptions['commodities'] as $comm)
                                <option value="{{ $comm }}" {{ $filters['commodity'] === $comm ? 'selected' : '' }}>{{ $comm }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-xl-3">
                        <label class="form-label small fw-semibold mb-1" for="mandiVariety">Variety</label>
                        <select id="mandiVariety" name="variety" class="form-select form-select-sm">
                            <option value="all">All Varieties</option>
                            @foreach($filterOptions['varieties'] as $var)
                                <option value="{{ $var }}" {{ $filters['variety'] === $var ? 'selected' : '' }}>{{ $var }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="form-label small fw-semibold mb-1" for="mandiDateFrom">Arrival From</label>
                        <input id="mandiDateFrom" type="date" name="date_from" class="form-control form-control-sm" value="{{ $filters['date_from'] }}">
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label class="form-label small fw-semibold mb-1" for="mandiDateTo">Arrival To</label>
                        <input id="mandiDateTo" type="date" name="date_to" class="form-control form-control-sm" value="{{ $filters['date_to'] }}">
                    </div>
                    <div class="col-12 col-md-6 col-xl-5 d-flex gap-2">
                        <button type="submit" class="btn-primary-modern btn-sm flex-grow-1"><i class="fas fa-filter"></i> Apply Filters</button>
                        <a href="{{ route('markets.agriculture') }}" class="btn-outline-modern btn-sm">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Genuine Historical Trend Chart (Built gradually across arrival dates) -->
        <div class="card-modern surface-card mb-4">
            <div class="card-header-custom">
                <h6>
                    <i class="fas fa-chart-area me-2 text-primary"></i>
                    Daily Modal Price History
                    @if(!empty($history['commodity_label']))
                        · {{ $history['commodity_label'] }} ({{ $history['unit'] }})
                    @endif
                </h6>
                <span class="small text-muted">No synthetic backfill — plots genuine accumulated arrival dates</span>
            </div>
            <div class="card-body-custom">
                @if($filters['commodity'] === 'all')
                    <div class="text-center py-3 text-muted small">
                        Select a specific <strong>Commodity</strong> above to inspect multi-day arrival trends as daily snapshots accumulate.
                    </div>
                @elseif(!$history['supported'])
                    <div class="text-center py-3 text-muted small">
                        <i class="fas fa-calendar-day me-1"></i>
                        {{ $history['distinct_dates'] }} genuine observation date stored for <strong>{{ $history['commodity_label'] }}</strong> so far.
                        The remote AGMARKNET snapshot endpoint provides daily arrivals without historical back-queries; daily trend charts render automatically as scheduled syncs accumulate 2+ arrival dates.
                    </div>
                @else
                    @if($history['distinct_varieties'] > 1)
                        <div class="small text-warning mb-2">
                            <i class="fas fa-info-circle me-1"></i> Averaged across {{ $history['distinct_varieties'] }} varieties — narrow the Variety filter for variety-specific pricing.
                        </div>
                    @endif
                    <div style="position:relative;height:260px;">
                        <canvas id="mandiHistoryChart"></canvas>
                    </div>
                @endif
            </div>
        </div>

        <!-- Mandi Prices Table -->
        <div class="card-modern surface-card mb-4">
            <div class="card-header-custom">
                <h6><i class="fas fa-tractor me-2 text-success"></i>Mandi Observations ({{ number_format($records->total()) }})</h6>
                <span class="small text-muted">Source: AGMARKNET / data.gov.in (OGD NDSAP)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-modern mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>State & District</th>
                            <th>Mandi / Market</th>
                            <th>Commodity & Variety</th>
                            <th class="text-end">Min (₹/Qtl)</th>
                            <th class="text-end">Max (₹/Qtl)</th>
                            <th class="text-end">Modal (₹/Qtl)</th>
                            <th>Arrival Date & Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($records as $row)
                            @php($fresh = $row->resolvedFreshness())
                            @php($isUnusualLow = ($row->modal_price !== null && $row->modal_price < 100) || ($row->min_price !== null && $row->min_price < 100))
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $row->state }}</div>
                                    <div class="small text-muted">{{ $row->district }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $row->market }}</div>
                                    <div style="font-size:0.72rem;" class="text-muted">{{ $row->source_name }}</div>
                                </td>
                                <td>
                                    <div class="fw-bold">{{ $row->commodity }}</div>
                                    <div class="small text-muted">{{ $row->variety }} · Grade: {{ $row->grade }}</div>
                                </td>
                                <td class="text-end text-nowrap">
                                    {{ $row->min_price !== null ? '₹' . number_format($row->min_price, 2) : '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    {{ $row->max_price !== null ? '₹' . number_format($row->max_price, 2) : '—' }}
                                </td>
                                <td class="text-end text-nowrap fw-bold text-primary">
                                    {{ $row->modal_price !== null ? '₹' . number_format($row->modal_price, 2) : '—' }}
                                    <div style="font-size:0.70rem;" class="text-muted fw-normal">{{ $row->currency }}/{{ $row->unit }}</div>
                                    @if($isUnusualLow)
                                        <span class="badge-modern badge-warning mt-1" style="font-size:0.65rem;" title="Original AGMARKNET record reports below ₹100/quintal (possible per-kg or placeholder entry); value preserved unmodified">
                                            Source &lt; ₹100/qtl
                                        </span>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    <div class="small fw-semibold">{{ $row->arrival_date?->format('M d, Y') ?? '—' }}</div>
                                    <span class="badge-modern {{ $fresh === 'end_of_day' ? 'badge-pending' : 'badge-rejected' }}" style="font-size:0.70rem;">
                                        {{ $row->freshnessLabel() }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    No AGMARKNET mandi records matched your current filters. Adjust filters or run <code>php artisan markets:sync --provider=data_gov_in --force</code>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($records->hasPages())
                <div class="card-body-custom border-top">
                    {{ $records->links() }}
                </div>
            @endif
        </div>

        <!-- Contributor / Admin Dataset Generation -->
        @if($canSaveDataset && $exportPermitted && $summary['total_records'] > 0)
            <div class="card-modern surface-card mb-4">
                <div class="card-header-custom">
                    <h6><i class="fas fa-database me-2 text-success"></i>Generate Market Databank Entry from Filtered Mandis</h6>
                    <span class="badge-modern badge-approved">NDSAP Open Data Permitted</span>
                </div>
                <div class="card-body-custom">
                    <form method="POST" action="{{ route('markets.agriculture.save-dataset') }}" class="row g-3 align-items-end">
                        @csrf
                        <input type="hidden" name="state" value="{{ $filters['state'] }}">
                        <input type="hidden" name="district" value="{{ $filters['district'] }}">
                        <input type="hidden" name="market" value="{{ $filters['market'] }}">
                        <input type="hidden" name="commodity" value="{{ $filters['commodity'] }}">
                        <input type="hidden" name="variety" value="{{ $filters['variety'] }}">
                        <input type="hidden" name="search" value="{{ $filters['search'] }}">
                        <input type="hidden" name="date_from" value="{{ $filters['date_from'] }}">
                        <input type="hidden" name="date_to" value="{{ $filters['date_to'] }}">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Dataset Title</label>
                            <input type="text" name="title" class="form-control form-control-sm" placeholder="Optional custom title (defaults to filtered scope)">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Category *</label>
                            <select name="category_id" class="form-select form-select-sm" required>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}" {{ stripos($cat->name, 'agri') !== false ? 'selected' : '' }}>{{ $cat->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Product *</label>
                            <select name="product_id" class="form-select form-select-sm" required>
                                @foreach($products as $prod)
                                    <option value="{{ $prod->id }}">{{ $prod->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold">Location *</label>
                            <select name="location_id" class="form-select form-select-sm" required>
                                @foreach($locations as $loc)
                                    <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn-primary-modern btn-sm w-100">
                                <i class="fas fa-plus-circle me-1"></i> Save Dataset
                            </button>
                        </div>
                        <div class="col-12">
                            <div class="small text-muted">
                                Preserves AGMARKNET / data.gov.in OGD NDSAP attribution, measurement unit (INR/Quintal), and observation date.
                                {{ auth()->user()->isAdmin() ? 'Admin submissions publish directly.' : 'Contributor submissions enter the approval queue.' }}
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endif

    <div class="alert alert-light border small text-muted mb-0">
        <i class="fas fa-shield-alt me-1"></i>
        <strong>License & Attribution:</strong> Data sourced from Directorate of Marketing & Inspection (DMI), Ministry of Agriculture and Farmers Welfare via <strong>AGMARKNET / data.gov.in</strong> under the National Data Sharing and Accessibility Policy (NDSAP). Prices are daily wholesale quotations per <strong>Quintal (100 kg)</strong> in Indian Rupees (INR) and are for informational research only.
    </div>
</div>
@endsection

@push('scripts')
@if($canViewMandi && $history['supported'])
<script nonce="@cspNonce">
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('mandiHistoryChart');
    if (!ctx) return;

    const labels = @json($history['labels']);
    const modal = @json($history['modal']);
    const minSeries = @json($history['min']);
    const maxSeries = @json($history['max']);

    new Chart(ctx, {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'Avg Modal Price (INR/Qtl)',
                    data: modal,
                    borderColor: '#059669',
                    backgroundColor: 'rgba(5, 150, 105, 0.12)',
                    fill: true,
                    tension: 0.25,
                },
                {
                    label: 'Floor Min (INR/Qtl)',
                    data: minSeries,
                    borderColor: '#0ea5e9',
                    borderDash: [4, 4],
                    fill: false,
                    tension: 0.2,
                },
                {
                    label: 'Peak Max (INR/Qtl)',
                    data: maxSeries,
                    borderColor: '#f59e0b',
                    borderDash: [4, 4],
                    fill: false,
                    tension: 0.2,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    labels: {
                        color: document.documentElement.getAttribute('data-theme') === 'dark' ? '#cbd5e1' : '#524b40'
                    }
                }
            },
            scales: {
                x: {
                    ticks: { color: document.documentElement.getAttribute('data-theme') === 'dark' ? '#cbd5e1' : '#524b40' },
                    grid: { color: document.documentElement.getAttribute('data-theme') === 'dark' ? 'rgba(148,163,184,0.14)' : 'rgba(17,24,39,0.07)' }
                },
                y: {
                    ticks: {
                        color: document.documentElement.getAttribute('data-theme') === 'dark' ? '#cbd5e1' : '#524b40',
                        callback: (val) => '₹' + Number(val).toLocaleString()
                    },
                    grid: { color: document.documentElement.getAttribute('data-theme') === 'dark' ? 'rgba(148,163,184,0.14)' : 'rgba(17,24,39,0.07)' }
                }
            }
        }
    });
});
</script>
@endif
@endpush
