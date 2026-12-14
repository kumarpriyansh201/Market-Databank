@extends('layouts.guest')
@section('title', 'About - Market Databank')

@section('content')
<!-- Hero -->
<section style="background:linear-gradient(135deg,#0f172a 0%,#134e4a 45%,#0d9488 100%);color:white;padding:5rem 0;">
    <div class="container text-center">
        <span class="badge bg-white bg-opacity-10 text-white px-3 py-2 mb-3" style="font-size:0.8rem;border-radius:8px">
            <i class="fas fa-info-circle me-1"></i> About Us
        </span>
        <h1 style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;font-size:2.5rem;">About Market Databank</h1>
        <p style="max-width:600px;margin:1rem auto 0;color:rgba(255,255,255,0.82);font-size:1.1rem;">
            Empowering businesses and researchers with reliable market intelligence through data-driven insights.
        </p>
    </div>
</section>

<!-- Mission -->
<section class="py-5">
    <div class="container">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-6">
                <span class="badge px-3 py-2 mb-3" style="background:#ccfbf1;color:#115e59;font-size:0.8rem;border-radius:8px">Our Mission</span>
                <h2 class="section-heading-dark" style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;color:#1f2937;font-size:clamp(1.6rem, 3vw, 2rem);">Making Market Data Accessible to Everyone</h2>
                <p class="section-copy-muted" style="color:#57534e;line-height:1.8;margin-top:1rem;">
                    Market Databank is a comprehensive platform designed to collect, store, analyze, and share market-related data.
                    We bridge the gap between data collectors and decision makers, ensuring that accurate and timely market information
                    is available to all stakeholders.
                </p>
                <p class="section-copy-muted" style="color:#57534e;line-height:1.8;margin-top:1rem;">
                    Our platform supports product prices, demand trends, supplier information, and market insights — helping
                    businesses, researchers, and consumers make better-informed decisions.
                </p>
            </div>
            <div class="col-lg-6">
                <div class="surface-subtle p-4 rounded-4 border">
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="about-card-surface" style="background:white;border-radius:12px;padding:1.35rem;text-align:center;border:1px solid rgba(17,24,39,0.06);">
                                <div style="font-size:2rem;font-weight:800;color:#0d9488;">{{ $stats['products'] }}+</div>
                                <div class="section-copy-muted" style="color:#57534e;font-size:0.85rem;">Products</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="about-card-surface" style="background:white;border-radius:12px;padding:1.35rem;text-align:center;border:1px solid rgba(17,24,39,0.06);">
                                <div style="font-size:2rem;font-weight:800;color:#10b981;">{{ $stats['data_points'] }}+</div>
                                <div class="section-copy-muted" style="color:#57534e;font-size:0.85rem;">Entries ({{ $stats['real_data_points'] ?? $stats['data_points'] }} Manual / {{ $stats['demo_data_points'] ?? 0 }} Demo)</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="about-card-surface" style="background:white;border-radius:12px;padding:1.35rem;text-align:center;border:1px solid rgba(17,24,39,0.06);">
                                <div style="font-size:2rem;font-weight:800;color:#f59e0b;">{{ $stats['locations'] }}+</div>
                                <div class="section-copy-muted" style="color:#57534e;font-size:0.85rem;">Locations</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="about-card-surface" style="background:white;border-radius:12px;padding:1.35rem;text-align:center;border:1px solid rgba(17,24,39,0.06);">
                                <div style="font-size:2rem;font-weight:800;color:#0f766e;">{{ $stats['users'] }}+</div>
                                <div class="section-copy-muted" style="color:#57534e;font-size:0.85rem;">Users</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Core Values -->
<section class="section-surface-warm py-5" style="background:#f4f1ea;">
    <div class="container py-2">
        <div class="text-center mb-5">
            <span class="badge px-3 py-2 mb-3" style="background:#ccfbf1;color:#115e59;font-size:0.8rem;border-radius:8px">Core Values</span>
            <h2 class="section-heading-dark" style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;color:#1f2937;font-size:clamp(1.6rem, 3vw, 2rem);">What Drives Us</h2>
        </div>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="about-card-surface" style="background:white;border-radius:16px;padding:2rem;text-align:center;border:1px solid rgba(17,24,39,0.08);height:100%;">
                    <div style="width:64px;height:64px;background:linear-gradient(135deg,#0d9488,#0f766e);border-radius:16px;display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:1.5rem;color:white;">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <h5 class="section-heading-dark" style="font-weight:700;color:#1f2937;">Data Accuracy</h5>
                    <p class="section-copy-muted" style="color:#57534e;font-size:0.875rem;">Every data point goes through a structured approval process to ensure reliability and accuracy.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="about-card-surface" style="background:white;border-radius:16px;padding:2rem;text-align:center;border:1px solid rgba(17,24,39,0.08);height:100%;">
                    <div style="width:64px;height:64px;background:linear-gradient(135deg,#10b981,#34d399);border-radius:16px;display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:1.5rem;color:white;">
                        <i class="fas fa-users"></i>
                    </div>
                    <h5 class="section-heading-dark" style="font-weight:700;color:#1f2937;">Community Driven</h5>
                    <p class="section-copy-muted" style="color:#57534e;font-size:0.875rem;">Built for researchers and contributors — verified submissions make our platform richer over time.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="about-card-surface" style="background:white;border-radius:16px;padding:2rem;text-align:center;border:1px solid rgba(17,24,39,0.08);height:100%;">
                    <div style="width:64px;height:64px;background:linear-gradient(135deg,#f59e0b,#fbbf24);border-radius:16px;display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:1.5rem;color:white;">
                        <i class="fas fa-globe"></i>
                    </div>
                    <h5 class="section-heading-dark" style="font-weight:700;color:#1f2937;">Open Access</h5>
                    <p class="section-copy-muted" style="color:#57534e;font-size:0.875rem;">We believe transparent market intelligence should be accessible for informed decision making.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Team / CTA -->
<section class="py-5">
    <div class="container text-center">
        <h2 class="section-heading-dark" style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;color:#1f2937;font-size:clamp(1.5rem, 3vw, 2rem);">Join Our Growing Community</h2>
        <p class="section-copy-muted" style="color:#57534e;max-width:600px;margin:1rem auto;">Whether you're a business owner, researcher, or data enthusiast, there's a place for you on Market Databank.</p>
        <div class="mt-4 d-flex gap-3 justify-content-center flex-wrap">
            <a href="{{ route('register') }}" class="btn px-4 py-2" style="background:linear-gradient(135deg,#0d9488,#0f766e);color:white;font-weight:600;border-radius:10px;">
                Sign Up Now <i class="fas fa-arrow-right ms-2"></i>
            </a>
            <a href="{{ route('home') }}" class="btn btn-outline-modern px-4 py-2" style="border-radius:10px;">
                Back to Home
            </a>
        </div>
    </div>
</section>
@endsection
