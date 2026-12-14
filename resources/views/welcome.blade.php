@extends('layouts.guest')
@section('title', 'Market Databank - Empowering Market Intelligence')

@push('styles')
<style nonce="@cspNonce">
    .hero-section {
        background: linear-gradient(135deg, #0f172a 0%, #134e4a 45%, #0d9488 100%);
        color: white;
        padding: 4.75rem 0;
        position: relative;
        overflow: hidden;
    }
    .hero-bg-img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: center right;
        opacity: 0.42;
        pointer-events: none;
        z-index: 0;
    }
    .hero-bg-overlay {
        position: absolute;
        inset: 0;
        background: linear-gradient(105deg, rgba(15, 23, 42, 0.90) 0%, rgba(19, 78, 74, 0.78) 55%, rgba(13, 148, 136, 0.58) 100%);
        pointer-events: none;
        z-index: 0;
    }
    .hero-section::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -20%;
        width: 600px;
        height: 600px;
        background: radial-gradient(circle, rgba(94,234,212,0.28), transparent 70%);
        border-radius: 50%;
    }
    .hero-section::after {
        content: '';
        position: absolute;
        bottom: -30%;
        left: -10%;
        width: 400px;
        height: 400px;
        background: radial-gradient(circle, rgba(251,191,36,0.22), transparent 70%);
        border-radius: 50%;
    }
    .hero-content { position: relative; z-index: 1; }
    .hero-content h1 { font-family: 'Space Grotesk Variable', sans-serif; font-size: clamp(2rem, 4vw, 3rem); font-weight: 700; line-height: 1.15; }
    .hero-content p { font-size: 1.08rem; color: rgba(255,255,255,0.84); max-width: 540px; }
    .hero-stats { display: flex; gap: 2.25rem; margin-top: 2.25rem; flex-wrap: wrap; }
    .hero-stat .value { font-size: 1.9rem; font-weight: 800; color: #99f6e4; line-height: 1.1; }
    .hero-stat .label { font-size: 0.8rem; color: rgba(255,255,255,0.72); margin-top: 0.25rem; }

    .feature-card {
        background: rgba(255,255,255,0.95);
        border-radius: 16px;
        padding: 1.75rem;
        border: 1px solid rgba(17,24,39,0.08);
        transition: transform 0.25s ease, box-shadow 0.25s ease;
        height: 100%;
        display: block;
        text-decoration: none;
        box-shadow: 0 8px 24px rgba(17,24,39,0.05);
    }
    .feature-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 18px 36px rgba(0,0,0,0.08);
    }
    .feature-card:focus-visible {
        outline: 3px solid rgba(13,148,136,0.35);
        outline-offset: 2px;
    }
    .feature-icon {
        width: 52px;
        height: 52px;
        border-radius: 13px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        margin-bottom: 1.1rem;
    }
    .feature-card h5 { font-family: 'Space Grotesk Variable', sans-serif; font-weight: 700; font-size: 1.05rem; color: #1f2937; }
    .feature-card p { color: #57534e; font-size: 0.875rem; line-height: 1.6; margin-bottom: 0; }

    .cta-section {
        background: linear-gradient(135deg, #0d9488, #0f766e);
        color: white;
        padding: 3.5rem 1.5rem;
        border-radius: 22px;
    }
    .how-it-works { background: #f4f1ea; padding: 4.5rem 0; }
    .step-number {
        width: 48px; height: 48px; border-radius: 50%;
        background: linear-gradient(135deg, #0d9488, #0f766e);
        color: white; font-weight: 700; display: flex;
        align-items: center; justify-content: center; margin-bottom: 1rem;
    }
    [data-theme="dark"] .feature-card h5 { color: #f8fafc; }
    [data-theme="dark"] .feature-card p { color: #cbd5e1; }
    @media (max-width: 767.98px) {
        .hero-section { padding: 3rem 0; }
        .how-it-works { padding: 3.25rem 0; }
        .cta-section { padding: 2.5rem 1.15rem; border-radius: 16px; }
    }
</style>
@endpush

@section('content')
<section class="hero-section">
    <img src="{{ asset('images/market-databank/hero-market-intelligence.webp') }}"
         alt=""
         width="1440"
         height="810"
         fetchpriority="high"
         decoding="async"
         class="hero-bg-img">
    <div class="hero-bg-overlay" aria-hidden="true"></div>
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-6 hero-content">
                <span class="badge bg-white bg-opacity-10 text-white px-3 py-2 mb-3" style="font-size:0.8rem;border-radius:8px">
                    <i class="fas fa-rocket me-1"></i> Market Intelligence Platform
                </span>
                <h1>Unlock the Power of <span style="color:#99f6e4">Market Data</span></h1>
                <p class="mt-3">Collect, analyze, and share market-related data including product prices, demand trends, supplier information, and market insights - all in one place.</p>
                <div class="mt-4 d-flex gap-3 flex-wrap">
                    <a href="{{ route('register') }}" class="btn btn-lg px-4 text-nowrap" style="background:#fcd34d;color:#1f2937;font-weight:700;border-radius:10px;font-size:0.95rem">
                        Get Started Free <i class="fas fa-arrow-right ms-2"></i>
                    </a>
                    <a href="{{ route('markets.index') }}" class="btn btn-lg btn-outline-light px-4 text-nowrap" style="border-radius:10px;font-size:0.95rem">
                        <i class="fas fa-broadcast-tower me-2"></i>Explore Live Markets
                    </a>
                </div>
                <div class="hero-stats">
                    <div class="hero-stat">
                        <div class="value">{{ $stats['products'] }}+</div>
                        <div class="label">Products Tracked</div>
                    </div>
                    <div class="hero-stat">
                        <div class="value">{{ $stats['data_points'] }}+</div>
                        <div class="label">Approved Entries ({{ $stats['real_data_points'] ?? $stats['data_points'] }} Manual, {{ $stats['demo_data_points'] ?? 0 }} Demo)</div>
                    </div>
                    <div class="hero-stat">
                        <div class="value">{{ $stats['locations'] }}+</div>
                        <div class="label">Locations</div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 d-none d-lg-flex justify-content-center" style="position:relative;z-index:1;">
                <div style="width:420px;min-height:340px;background:rgba(255,255,255,0.06);border-radius:20px;backdrop-filter:blur(10px);border:1px solid rgba(255,255,255,0.1);padding:1.75rem;display:flex;flex-direction:column;gap:0.9rem;">
                    <div style="background:rgba(255,255,255,0.1);border-radius:12px;padding:1rem;display:flex;align-items:center;gap:1rem;">
                        <div style="width:40px;height:40px;background:#99f6e4;color:#0f172a;border-radius:10px;display:flex;align-items:center;justify-content:center"><i class="fas fa-chart-line"></i></div>
                        <div><div style="font-weight:600;font-size:0.9rem">Price Trends</div><div style="font-size:0.75rem;color:rgba(255,255,255,0.72)">Live &amp; EOD market analytics</div></div>
                    </div>
                    <div style="background:rgba(255,255,255,0.1);border-radius:12px;padding:1rem;display:flex;align-items:center;gap:1rem;">
                        <div style="width:40px;height:40px;background:#10b981;border-radius:10px;display:flex;align-items:center;justify-content:center"><i class="fas fa-database"></i></div>
                        <div><div style="font-weight:600;font-size:0.9rem">Market Database</div><div style="font-size:0.75rem;color:rgba(255,255,255,0.6)">Comprehensive data collection</div></div>
                    </div>
                    <div style="background:rgba(255,255,255,0.1);border-radius:12px;padding:1rem;display:flex;align-items:center;gap:1rem;">
                        <div style="width:40px;height:40px;background:#f59e0b;border-radius:10px;display:flex;align-items:center;justify-content:center"><i class="fas fa-file-alt"></i></div>
                        <div><div style="font-weight:600;font-size:0.9rem">Reports</div><div style="font-size:0.75rem;color:rgba(255,255,255,0.6)">Download detailed reports</div></div>
                    </div>
                    <div style="background:rgba(255,255,255,0.1);border-radius:12px;padding:1rem;display:flex;align-items:center;gap:1rem;">
                        <div style="width:40px;height:40px;background:#ef4444;border-radius:10px;display:flex;align-items:center;justify-content:center"><i class="fas fa-bell"></i></div>
                        <div><div style="font-weight:600;font-size:0.9rem">Notifications</div><div style="font-size:0.75rem;color:rgba(255,255,255,0.6)">Stay updated with alerts</div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

@if(isset($tickerQuotes) && $tickerQuotes->isNotEmpty())
<section class="py-3 border-bottom" style="background: #0f172a; color: #e2e8f0;">
    <div class="container d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex flex-wrap align-items-center gap-3 small">
            <span class="badge" style="background: rgba(45,212,191,0.16); color: #5eead4;" title="Publicly displayable quotes and authorized evaluation feeds with provider freshness labels">
                <i class="fas fa-broadcast-tower me-1"></i> Market Snapshot
            </span>
            @foreach($tickerQuotes as $tAsset)
                @php($tq = $tAsset->latestQuote)
                <a href="{{ route('markets.show', $tAsset->symbol) }}"
                   title="{{ $tAsset->displayTickerLabel() }} — {{ $tq?->freshnessLabel() ?? 'Latest' }}"
                   class="text-decoration-none d-inline-flex align-items-center gap-1"
                   style="color: #f8fafc;">
                    <strong>{{ $tAsset->shortTickerSymbol() }}</strong>
                    <span>{{ $tAsset->formatPrice($tq?->price) }}</span>
                    @if($tq?->percentage_change !== null)
                        <span style="color: {{ $tq->percentage_change >= 0 ? '#34d399' : '#f87171' }}; font-size: 0.78rem;">
                            {{ $tq->percentage_change >= 0 ? '+' : '' }}{{ number_format($tq->percentage_change, 2) }}%
                        </span>
                    @endif
                    <span class="badge bg-white bg-opacity-10 text-light fw-normal" style="font-size:0.65rem;">{{ $tq?->freshnessLabel() ?? 'Latest' }}</span>
                </a>
            @endforeach
        </div>
        <a href="{{ route('markets.index') }}" class="small fw-semibold text-decoration-none" style="color: #5eead4;">
            Open Live Markets <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>
</section>
@endif

<section class="py-4 border-bottom">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h2 class="h5 fw-bold section-heading-dark mb-0" style="font-family:'Space Grotesk Variable',sans-serif;">Explore Market Coverage</h2>
                <p class="small section-copy-muted mb-0" style="color:#57534e;">Browse equities, cryptocurrency, ECB currency benchmarks, spot metals, Indian AGMARKNET mandis, and financial news.</p>
            </div>
            <a href="{{ route('markets.index') }}" class="btn btn-sm btn-outline-modern">View All Assets</a>
        </div>
        <div class="row g-3">
            @php($homeCategories = [
                ['key' => 'indian_equity', 'title' => 'Stock Markets', 'desc' => 'NSE/BSE & US equities + ETF proxies', 'url' => route('markets.index', ['category' => 'global_equity'])],
                ['key' => 'crypto', 'title' => 'Cryptocurrency', 'desc' => 'BTC, ETH, SOL & BNB spot feeds', 'url' => route('markets.index', ['category' => 'crypto'])],
                ['key' => 'currency', 'title' => 'Forex & INR Rates', 'desc' => 'ECB USD/INR, EUR/INR & GBP/INR', 'url' => route('markets.index', ['category' => 'currency'])],
                ['key' => 'commodity', 'title' => 'Gold & Commodities', 'desc' => 'Spot Gold, Silver, Copper & energy', 'url' => route('markets.index', ['category' => 'commodity'])],
                ['key' => 'agriculture', 'title' => 'Indian Mandis', 'desc' => 'AGMARKNET daily grain & crop rates', 'url' => route('markets.agriculture')],
                ['key' => 'news', 'title' => 'Market News', 'desc' => 'Curated financial & business headlines', 'url' => route('news.index')],
            ])
            @foreach($homeCategories as $hc)
                <div class="col-6 col-md-4 col-lg-2">
                    <a href="{{ $hc['url'] }}" class="feature-card p-3 d-flex flex-column h-100">
                        <x-market-category-visual :category="$hc['key']" width="120" height="72" class="w-100 mb-2" />
                        <div class="fw-bold small section-heading-dark" style="font-family:'Space Grotesk Variable',sans-serif;">{{ $hc['title'] }}</div>
                        <div class="section-copy-muted" style="font-size:0.74rem;line-height:1.35;">{{ $hc['desc'] }}</div>
                    </a>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="text-center mb-5">
            <span class="badge px-3 py-2 mb-3" style="background:#ccfbf1;color:#115e59;font-size:0.8rem;border-radius:8px">Features</span>
            <h2 class="section-heading-dark" style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;color:#1f2937;font-size:clamp(1.6rem, 3vw, 2.2rem)">Everything You Need for Market Intelligence</h2>
            <p class="section-copy-muted" style="color:#57534e;max-width:600px;margin:0.75rem auto 0;">Collect, verify, analyze, and share market datasets alongside live benchmarks and Indian agricultural mandi prices.</p>
        </div>
        <div class="row g-4">
            <div class="col-md-4">
                <a class="feature-card" href="{{ auth()->check() ? ((auth()->user()->isAdmin() || auth()->user()->isContributor()) ? route('market-data.create') : route('market-data.index')) : route('login') }}">
                    <div class="feature-icon bg-gradient-primary"><i class="fas fa-database text-white"></i></div>
                    <h5>Data Collection</h5>
                    <p>Easily submit and collect market data including prices, demand levels, supply information, and more.</p>
                </a>
            </div>
            <div class="col-md-4">
                <a class="feature-card" href="{{ auth()->check() ? (auth()->user()->isContributor() ? route('analytics') : route('market-data.index')) : route('login') }}">
                    <div class="feature-icon" style="background:linear-gradient(135deg,#10b981,#34d399)"><i class="fas fa-chart-bar text-white"></i></div>
                    <h5>Data Visualization</h5>
                    <p>Interactive charts and graphs to visualize market trends, price movements, and demand-supply dynamics.</p>
                </a>
            </div>
            <div class="col-md-4">
                <a class="feature-card" href="{{ auth()->check() ? route('market-data.index') : route('login') }}">
                    <div class="feature-icon" style="background:linear-gradient(135deg,#f59e0b,#fbbf24)"><i class="fas fa-search text-white"></i></div>
                    <h5>Smart Search</h5>
                    <p>Powerful search and filtering system to find specific market data by product, location, date, and more.</p>
                </a>
            </div>
            <div class="col-md-4">
                <a class="feature-card" href="{{ auth()->check() ? ((auth()->user()->isAdmin() || auth()->user()->isContributor()) ? route('reports.create') : route('reports.index')) : route('login') }}">
                    <div class="feature-icon" style="background:linear-gradient(135deg,#ef4444,#f87171)"><i class="fas fa-file-pdf text-white"></i></div>
                    <h5>Report Generation</h5>
                    <p>Generate comprehensive reports with market analysis, price trends, and demand-supply insights.</p>
                </a>
            </div>
            <div class="col-md-4">
                <a class="feature-card" href="{{ auth()->check() ? (auth()->user()->isAdmin() ? route('admin.approvals') : route('dashboard')) : route('login') }}">
                    <div class="feature-icon" style="background:linear-gradient(135deg,#06b6d4,#22d3ee)"><i class="fas fa-check-double text-white"></i></div>
                    <h5>Data Approval</h5>
                    <p>Quality-assured data with admin review and approval workflow before publishing.</p>
                </a>
            </div>
            <div class="col-md-4">
                <a class="feature-card" href="{{ auth()->check() ? route('notifications') : route('login') }}">
                    <div class="feature-icon" style="background:linear-gradient(135deg,#8b5cf6,#a78bfa)"><i class="fas fa-bell text-white"></i></div>
                    <h5>Notifications</h5>
                    <p>Stay informed with real-time notifications about data approvals, updates, and market changes.</p>
                </a>
            </div>
        </div>
    </div>
</section>

<section class="how-it-works">
    <div class="container">
        <div class="text-center mb-5">
            <span class="badge px-3 py-2 mb-3" style="background:#ccfbf1;color:#115e59;font-size:0.8rem;border-radius:8px">How It Works</span>
            <h2 class="section-heading-dark" style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;color:#1f2937;font-size:clamp(1.6rem, 3vw, 2.2rem)">Simple Steps to Get Started</h2>
        </div>
        <div class="row g-4">
            <div class="col-sm-6 col-lg-3 text-center">
                <div class="step-number mx-auto">1</div>
                <h5 class="section-heading-dark" style="font-weight:700;font-size:1rem">Register</h5>
                <p class="section-copy-muted" style="color:#57534e;font-size:0.85rem">Create your free account and choose your role.</p>
            </div>
            <div class="col-sm-6 col-lg-3 text-center">
                <div class="step-number mx-auto">2</div>
                <h5 class="section-heading-dark" style="font-weight:700;font-size:1rem">Submit Data</h5>
                <p class="section-copy-muted" style="color:#57534e;font-size:0.85rem">Contribute market data with prices and trends.</p>
            </div>
            <div class="col-sm-6 col-lg-3 text-center">
                <div class="step-number mx-auto">3</div>
                <h5 class="section-heading-dark" style="font-weight:700;font-size:1rem">Analyze</h5>
                <p class="section-copy-muted" style="color:#57534e;font-size:0.85rem">View interactive charts and analytics.</p>
            </div>
            <div class="col-sm-6 col-lg-3 text-center">
                <div class="step-number mx-auto">4</div>
                <h5 class="section-heading-dark" style="font-weight:700;font-size:1rem">Download</h5>
                <p class="section-copy-muted" style="color:#57534e;font-size:0.85rem">Generate and download detailed reports.</p>
            </div>
        </div>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="cta-section text-center">
            <h2 style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;font-size:clamp(1.5rem, 3vw, 2rem)">Ready to Make Data-Driven Decisions?</h2>
            <p style="color:rgba(255,255,255,0.88);max-width:540px;margin:1rem auto;">Explore verified community datasets, Indian AGMARKNET mandi quotes, and research tools in one unified workspace.</p>
            <div class="d-flex justify-content-center gap-3 flex-wrap mt-3">
                <a href="{{ route('register') }}" class="btn btn-lg px-4" style="background:#fef3c7;color:#1f2937;font-weight:700;border-radius:10px">
                    Start Free Today <i class="fas fa-arrow-right ms-2"></i>
                </a>
                <a href="{{ route('markets.agriculture') }}" class="btn btn-lg btn-outline-light px-4" style="border-radius:10px">
                    <i class="fas fa-seedling me-2"></i>Indian Mandis
                </a>
            </div>
        </div>
    </div>
</section>
@endsection
