<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Market Databank')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script nonce="@cspNonce">
        if (localStorage.getItem('darkMode') === 'true') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    </script>




    <style nonce="@cspNonce">
        :root {
            --primary: #0d9488;
            --primary-light: #5eead4;
            --primary-dark: #0f766e;
            --secondary: #f97316;
            --accent: #f59e0b;
            --dark: #111827;
            --gray-50: #fdfcf9;
            --gray-100: #f4f1ea;
            --gray-200: #e7dfd1;
            --gray-300: #d2c6b1;
            --gray-500: #6b6356;
            --gray-700: #2f2c26;
            --gray-900: #1c1917;
            --surface-card: #ffffff;
            --surface-subtle: #f8f6f1;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Manrope Variable', sans-serif;
            background:
                radial-gradient(circle at 10% 8%, rgba(13, 148, 136, 0.10), transparent 20%),
                radial-gradient(circle at 90% 95%, rgba(249, 115, 22, 0.09), transparent 20%),
                var(--gray-50);
            color: var(--gray-700);
            overflow-x: hidden;
            line-height: 1.55;
        }
        a:focus-visible,
        button:focus-visible,
        input:focus-visible,
        select:focus-visible {
            outline: 2px solid var(--primary);
            outline-offset: 2px;
        }
        .skip-link {
            position: absolute; left: 0.75rem; top: -3rem; background: var(--primary-dark); color: #fff;
            padding: 0.5rem 0.9rem; border-radius: 8px; font-size: 0.85rem; font-weight: 600; text-decoration: none; z-index: 2000;
        }
        .skip-link:focus { top: 0.75rem; color: #fff; }
        input.form-control.form-control-sm { height: 34px; min-height: 34px; padding: 0.3rem 0.65rem; font-size: 0.84rem; }
        select.form-select:not([multiple]):not([size]) {
            height: 40px; min-height: 40px; padding: 0.45rem 2.25rem 0.45rem 0.85rem;
            -webkit-appearance: none; -moz-appearance: none; appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23475569' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
            background-repeat: no-repeat; background-position: right 0.75rem center; background-size: 14px 10px;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        select.form-select.form-select-sm:not([multiple]):not([size]) {
            height: 34px; min-height: 34px; padding: 0.3rem 2rem 0.3rem 0.65rem; font-size: 0.84rem;
            background-position: right 0.6rem center;
        }
        select::picker-icon, select::-ms-expand { display: none; }
        .guest-theme-btn {
            width: 38px; height: 38px; border-radius: 9px; border: 1px solid rgba(17, 24, 39, 0.12);
            background: rgba(255, 255, 255, 0.85); color: #44403c; display: inline-flex;
            align-items: center; justify-content: center; cursor: pointer;
        }
        .guest-theme-btn:hover { border-color: var(--primary); color: var(--primary-dark); }
        .text-primary { color: var(--primary) !important; }

        /* ── Navbar ── */
        .navbar-custom {
            background: rgba(255,255,255,0.88);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(17,24,39,0.08);
            padding: 1rem 0;
        }
        .navbar-custom .navbar-brand {
            font-family: 'Space Grotesk Variable', sans-serif;
            font-weight: 700;
            font-size: 1.3rem;
            color: #1f2937;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .navbar-custom .navbar-brand .brand-icon {
            width: 36px;
            height: 36px;
            background: linear-gradient(135deg, var(--primary), #0f766e);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        .navbar-custom .nav-link {
            color: #44403c;
            font-weight: 500;
            font-size: 0.9rem;
            padding: 0.5rem 1rem !important;
            transition: color 0.2s;
        }
        .navbar-custom .nav-link:hover { color: #0f766e; }

        .btn-get-started {
            background: linear-gradient(135deg, var(--primary), #0f766e);
            color: white;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.3s;
        }
        .btn-get-started:hover,
        .btn-get-started:focus,
        .btn-get-started:focus-visible {
            transform: translateY(-1px);
            box-shadow: 0 10px 24px rgba(13,148,136,0.35);
            background: linear-gradient(135deg, var(--primary), #0f766e);
            color: white;
        }
        .bg-gradient-primary {
            background: linear-gradient(135deg, var(--primary), #0f766e);
            color: white;
        }
        .footer-contact-item {
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        body {
            overflow-x: hidden;
        }

        /* ── Login Modal ── */
        .login-modal .modal-content {
            border: 0;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 30px 80px rgba(15, 23, 42, 0.35);
        }
        .login-modal .modal-dialog {
            max-width: 980px;
        }
        .login-modal-left {
            background:
                linear-gradient(155deg, rgba(15, 23, 42, 0.84) 0%, rgba(19, 78, 74, 0.78) 55%, rgba(20, 184, 166, 0.70) 100%),
                url('/images/market-databank/auth-research-panel.webp') center/cover no-repeat;
            color: #ecfeff;
            padding: 2rem 1.6rem;
            min-height: 330px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        .login-modal-left::before {
            content: '';
            position: absolute;
            top: -35%;
            right: -20%;
            width: 320px;
            height: 320px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(255,255,255,0.22), transparent 72%);
        }
        .login-modal-left h2 {
            font-family: 'Space Grotesk Variable', sans-serif;
            font-size: 2.35rem;
            font-weight: 700;
            line-height: 1.05;
            position: relative;
            z-index: 1;
        }
        .login-modal-left p {
            margin-top: 1rem;
            font-size: 0.92rem;
            color: rgba(236,254,255,0.85);
            max-width: 360px;
            position: relative;
            z-index: 1;
        }
        .login-modal-right {
            background: #ffffff;
            padding: 1.6rem 1.4rem;
        }
        .login-modal-title {
            font-family: 'Space Grotesk Variable', sans-serif;
            font-size: 1.05rem;
            font-weight: 700;
            color: #374151;
        }
        .login-google-btn {
            border: 1px solid #dbe2ea;
            border-radius: 10px;
            height: 44px;
            width: 100%;
            background: #fff;
            color: #334155;
            font-weight: 600;
        }
        .login-google-btn:hover {
            border-color: #cbd5e1;
            background: #f8fafc;
        }
        .login-divider {
            text-align: center;
            color: #6b7280;
            margin: 0.5rem 0 0.7rem;
        }
        .login-modal .form-control {
            border-radius: 10px;
            border: 1px solid #dbe2ea;
            min-height: 42px;
        }
        .login-modal .form-control:focus {
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96,165,250,0.22);
        }
        .btn-login-submit {
            width: 100%;
            border: 0;
            min-height: 42px;
            border-radius: 10px;
            background: linear-gradient(135deg, #0d9488, #0f766e);
            color: #fff;
            font-weight: 700;
        }
        .btn-login-submit:hover {
            color: #fff;
            box-shadow: 0 12px 28px rgba(15,118,110,0.3);
        }
        .btn-admin-portal {
            width: 100%;
            border-radius: 10px;
            border: 1px solid #fecaca;
            color: #991b1b;
            background: #fff5f5;
            font-weight: 600;
            min-height: 40px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
        }
        .btn-admin-portal:hover {
            color: #7f1d1d;
            background: #fee2e2;
        }

        .password-toggle {
            position: relative;
        }
        .password-toggle .toggle-btn {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #64748b;
            font-size: 0.95rem;
            transition: color 0.2s;
            z-index: 10;
            padding: 0.5rem;
        }
        .password-toggle .toggle-btn:hover {
            color: #0d9488;
        }
        .password-toggle .form-control {
            padding-right: 2.5rem;
        }

        @media (max-width: 991.98px) {
            .login-modal .modal-dialog {
                max-width: 94vw;
            }
            .login-modal-left { display: none; }
            .login-modal-title { font-size: 1.8rem; }
        }

        /* ── Footer ── */
        .footer {
            background:
                linear-gradient(160deg, #111827 0%, #1f2937 40%, #0f766e 120%);
            color: rgba(255,255,255,0.7);
            padding: 3rem 0 1.5rem;
        }
        .footer h5 {
            color: white;
            font-family: 'Space Grotesk Variable', sans-serif;
            font-size: 1rem;
            margin-bottom: 1rem;
        }
        .footer a { color: rgba(255,255,255,0.6); text-decoration: none; font-size: 0.875rem; transition: color 0.2s; }
        .footer a:hover { color: #fcd34d; }
        .footer-bottom { border-top: 1px solid rgba(255,255,255,0.1); padding-top: 1.5rem; margin-top: 2rem; }

        [data-theme="dark"] {
            --primary: #2dd4bf;
            --primary-dark: #14b8a6;
            --gray-50: #0f172a;
            --gray-100: #1e293b;
            --gray-200: #334155;
            --gray-300: #475569;
            --gray-500: #94a3b8;
            --gray-700: #e2e8f0;
            --gray-900: #f8fafc;
            --surface-card: #1e293b;
            --surface-subtle: #0f172a;
        }
        [data-theme="dark"] body { background: linear-gradient(160deg, #0b1120 0%, #0f172a 55%, #0c1f24 100%); color: #f1f5f9; }
        [data-theme="dark"] .navbar-custom { background: rgba(15, 23, 42, 0.94) !important; border-bottom-color: #334155 !important; }
        [data-theme="dark"] .navbar-custom .navbar-brand { color: #f8fafc !important; }
        [data-theme="dark"] .navbar-custom .nav-link { color: #cbd5e1 !important; }
        [data-theme="dark"] .navbar-custom .nav-link:hover,
        [data-theme="dark"] .navbar-custom .nav-link.text-primary { color: #5eead4 !important; }
        [data-theme="dark"] .navbar-toggler { border-color: #475569; }
        [data-theme="dark"] .navbar-toggler-icon { filter: invert(1); }
        [data-theme="dark"] .guest-theme-btn { background: #1e293b; border-color: #334155; color: #f1f5f9; }
        [data-theme="dark"] .card-modern,
        [data-theme="dark"] .surface-card,
        [data-theme="dark"] .feature-card { background: rgba(30, 41, 59, 0.92) !important; border-color: #334155 !important; color: #f1f5f9 !important; }
        [data-theme="dark"] .surface-subtle { background: #0f172a !important; border-color: #334155 !important; color: #f1f5f9 !important; }
        [data-theme="dark"] .card-modern .card-header-custom { border-bottom-color: #334155; }
        [data-theme="dark"] .table { --bs-table-bg: transparent; --bs-table-color: #f1f5f9; --bs-table-border-color: #334155; color: #f1f5f9; }
        [data-theme="dark"] .table-modern thead th { background: #0f172a; border-bottom-color: #334155; color: #cbd5e1; }
        [data-theme="dark"] .table-modern tbody td { border-bottom-color: #334155; color: #f1f5f9; }
        [data-theme="dark"] .form-control,
        [data-theme="dark"] .form-select { background-color: #0f172a; border-color: #334155; color: #f1f5f9; }
        [data-theme="dark"] input::placeholder { color: #94a3b8; opacity: 0.85; }
        [data-theme="dark"] select.form-select:not([multiple]):not([size]) {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23cbd5e1' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
        }
        [data-theme="dark"] .btn-outline-modern { background: rgba(15, 23, 42, 0.7); border-color: #475569; color: #f1f5f9 !important; }
        [data-theme="dark"] .btn-outline-modern:hover { border-color: #2dd4bf; color: #5eead4 !important; }
        [data-theme="dark"] .text-muted { color: #94a3b8 !important; }
        [data-theme="dark"] .text-primary { color: #5eead4 !important; }
        [data-theme="dark"] .bg-secondary-subtle { background-color: rgba(148, 163, 184, 0.18) !important; color: #e2e8f0 !important; }
        [data-theme="dark"] .text-secondary-emphasis { color: #e2e8f0 !important; }
        [data-theme="dark"] .bg-info-subtle { background-color: rgba(56, 189, 248, 0.2) !important; color: #bae6fd !important; }
        [data-theme="dark"] .text-info-emphasis { color: #7dd3fc !important; }
        [data-theme="dark"] .login-modal-right { background: #1e293b; color: #f1f5f9; }
        [data-theme="dark"] .login-modal-title { color: #f8fafc; }
        [data-theme="dark"] .login-google-btn { background: #0f172a; border-color: #334155; color: #f1f5f9; }
        [data-theme="dark"] .how-it-works { background: #0f172a !important; }
        [data-theme="dark"] .section-surface-warm { background: #0f172a !important; }
        [data-theme="dark"] .section-heading-dark { color: #f8fafc !important; }
        [data-theme="dark"] .section-copy-muted { color: #cbd5e1 !important; }
        [data-theme="dark"] .about-card-surface { background: #1e293b !important; border-color: #334155 !important; }
        [data-theme="dark"] .page-link { background-color: #1e293b; border-color: #334155; color: #e2e8f0; }
        [data-theme="dark"] .page-item.active .page-link { background-color: #14b8a6; border-color: #14b8a6; color: #0f172a; }
        [data-theme="dark"] .breadcrumb-item.active,
        [data-theme="dark"] .breadcrumb-item + .breadcrumb-item::before { color: #94a3b8; }
        [data-theme="dark"] code { color: #5eead4; background: rgba(45, 212, 191, 0.12); padding: 0.1rem 0.3rem; border-radius: 4px; }

        @yield('page-styles')
    </style>
    @stack('styles')
</head>
<body>
    <a href="#guestMain" class="skip-link">Skip to main content</a>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-custom sticky-top">
        <div class="container">
            <a class="navbar-brand" href="{{ route('home') }}">
                <span class="brand-icon"><i class="fas fa-chart-line"></i></span>
                Market Databank
            </a>
            <div class="d-flex align-items-center gap-2 order-lg-3">
                <button type="button" id="guestDarkModeToggle" class="guest-theme-btn" data-guest-darkmode-toggle aria-label="Toggle Dark Mode" title="Toggle Dark Mode">
                    <i class="fas fa-moon"></i>
                </button>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
            </div>
            <div class="collapse navbar-collapse order-lg-2" id="navbarNav">
                <ul class="navbar-nav ms-auto me-lg-3">
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('home') ? 'fw-bold text-primary' : '' }}" href="{{ route('home') }}">Home</a></li>
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('markets.*') ? 'fw-bold text-primary' : '' }}" href="{{ route('markets.index') }}">Live Markets</a></li>
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('news.*') ? 'fw-bold text-primary' : '' }}" href="{{ route('news.index') }}">Market News</a></li>
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('about') ? 'fw-bold text-primary' : '' }}" href="{{ route('about') }}">About</a></li>
                </ul>
                <div class="mt-2 mt-lg-0">
                    @guest
                        <button type="button" class="btn btn-get-started w-100 w-lg-auto" data-bs-toggle="modal" data-bs-target="#loginModal">
                            Login / Sign up
                        </button>
                    @else
                        <a href="{{ route('dashboard') }}" class="btn btn-get-started w-100 w-lg-auto">Dashboard</a>
                    @endguest
                </div>
            </div>
        </div>
    </nav>

    <main id="guestMain">
        @yield('content')
    </main>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="row">
                <div class="col-md-6 col-lg-4 mb-4">
                    <h5><i class="fas fa-chart-line me-2"></i>Market Databank</h5>
                    <p style="font-size:0.875rem;">A comprehensive platform for collecting, analyzing, and sharing market data to empower better business decisions.</p>
                </div>
                <div class="col-md-6 col-lg-2 mb-4">
                    <h5>Platform</h5>
                    <div class="d-flex flex-column gap-2">
                        <a href="{{ route('home') }}">Home</a>
                        <a href="{{ route('about') }}">About</a>
                        <a href="{{ route('login') }}">Login</a>
                        <a href="{{ route('register') }}">Register</a>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3 mb-4">
                    <h5>Features</h5>
                    <div class="d-flex flex-column gap-2">
                        <a href="{{ route('markets.index') }}">Live Markets</a>
                        <a href="{{ route('news.index') }}">Market News</a>
                        <a href="{{ auth()->check() ? (auth()->user()->isContributor() ? route('analytics') : route('market-data.index')) : route('login') }}">Market Analytics</a>
                        <a href="{{ auth()->check() ? route('reports.index') : route('login') }}">Data Reports</a>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3 mb-4">
                    <h5>Policies</h5>
                    <div class="d-flex flex-column gap-2">
                        <a href="{{ route('privacy') }}">Privacy</a>
                        <a href="{{ route('terms') }}">Terms</a>
                        <a href="{{ route('markets.index') }}">Provider disclosures</a>
                    </div>
                </div>
            </div>
            <div class="footer-bottom text-center">
                <p style="font-size:0.8rem;margin:0;">&copy; {{ date('Y') }} Market Databank · Educational / portfolio project · Informational use only.</p>
            </div>
        </div>
    </footer>

    @guest
    <div class="modal fade login-modal" id="loginModal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="loginModalLabel" aria-describedby="loginModalDescription" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="row g-0">
                    <div class="col-lg-6 login-modal-left">
                        <h2>Trusted Market<br>Intelligence.</h2>
                        <p>Access admin-approved datasets, price benchmarks, and analytical reports in one place.</p>
                    </div>
                    <div class="col-lg-6 login-modal-right">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h3 id="loginModalLabel" class="login-modal-title mb-0">Welcome to Market Databank</h3>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        @if($errors->any())
                            <div class="alert alert-danger py-2 px-3 mt-2" style="border-radius:10px;font-size:0.85rem;border:none;background:#fee2e2;color:#991b1b;">
                                {{ $errors->first() }}
                            </div>
                        @endif

                        <p id="loginModalDescription" class="visually-hidden">Sign in with Google or your Market Databank email and password.</p>
                        <a href="{{ route('auth.google.redirect') }}" class="login-google-btn mt-3 d-inline-flex align-items-center justify-content-center text-decoration-none">
                            <i class="fab fa-google me-2" style="color:#ea4335"></i> Continue with Google
                        </a>

                        <div class="login-divider">or</div>

                        <form method="POST" action="{{ route('login') }}">
                            @csrf
                            <div class="mb-3">
                                <label class="visually-hidden" for="loginModalEmail">Email address</label>
                                <input type="email" class="form-control" id="loginModalEmail" name="email" value="{{ old('email') }}" placeholder="Your Email Address" autocomplete="username" required>
                            </div>
                            <div class="mb-2 password-toggle">
                                <label class="visually-hidden" for="modalPassword">Password</label>
                                <input type="password" class="form-control" id="modalPassword" name="password" placeholder="Password" autocomplete="current-password" required>
                                <button type="button" class="toggle-btn" data-toggle-modal-password aria-controls="modalPassword" aria-pressed="false" aria-label="Show password">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="mb-3 d-flex justify-content-between align-items-center">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="remember" id="rememberModal">
                                    <label class="form-check-label" for="rememberModal" style="font-size:0.85rem;color:#64748b;">Remember me</label>
                                </div>
                                <a href="{{ route('password.request') }}" style="font-size:0.85rem;font-weight:600;color:#0f766e;text-decoration:none;">Forgot password?</a>
                            </div>
                            <button type="submit" class="btn btn-login-submit">Continue</button>
                        </form>

                        <p class="text-center mt-3 mb-2" style="font-size:0.95rem;color:#6b7280;">
                            New here? <a href="{{ route('register') }}" style="font-weight:700;color:#0f766e;">Create account</a>
                        </p>

                        <a href="{{ route('admin.login') }}" class="btn-admin-portal mt-2">
                            <i class="fas fa-user-shield"></i> Admin Login
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endguest


    <script nonce="@cspNonce">
        function updateGuestDarkModeIcon() {
            const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            const btn = document.getElementById('guestDarkModeToggle');
            if (btn) {
                const icon = btn.querySelector('i');
                if (icon) {
                    icon.classList.remove('fa-sun', 'fa-moon');
                    icon.classList.add(isDark ? 'fa-sun' : 'fa-moon');
                }
                btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            }
        }
        function toggleGuestDarkMode() {
            const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            if (isDark) {
                document.documentElement.removeAttribute('data-theme');
                localStorage.setItem('darkMode', 'false');
            } else {
                document.documentElement.setAttribute('data-theme', 'dark');
                localStorage.setItem('darkMode', 'true');
            }
            updateGuestDarkModeIcon();
            if (typeof window.Chart !== 'undefined' && window.Chart.instances) {
                const dark = document.documentElement.getAttribute('data-theme') === 'dark';
                const tickCol = dark ? '#cbd5e1' : '#524b40';
                const gridCol = dark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(17, 24, 39, 0.07)';
                Object.values(window.Chart.instances).forEach(chart => {
                    if (!chart?.options) return;
                    if (chart.options.plugins?.legend?.labels) chart.options.plugins.legend.labels.color = tickCol;
                    if (chart.options.scales) {
                        Object.values(chart.options.scales).forEach(s => {
                            if (!s) return;
                            s.ticks = { ...(s.ticks || {}), color: tickCol };
                            s.grid = { ...(s.grid || {}), color: gridCol };
                        });
                    }
                    chart.update('none');
                });
            }
        }
        document.addEventListener('DOMContentLoaded', function () {
            updateGuestDarkModeIcon();
            document.getElementById('guestDarkModeToggle')?.addEventListener('click', toggleGuestDarkMode);
        });
        document.addEventListener('error', function (e) {
            const img = e.target;
            if (img instanceof HTMLImageElement && img.dataset.fallbackSrc && !img.dataset.fallbackApplied) {
                img.dataset.fallbackApplied = '1';
                img.src = img.dataset.fallbackSrc;
                img.nextElementSibling?.classList.remove('d-none');
            }
        }, true);
    </script>
    @guest
    <script nonce="@cspNonce">
        function toggleModalPassword(btn) {
            const field = document.getElementById('modalPassword');
            const icon = btn.querySelector('i');
            if (!field || !icon) return;

            if (field.type === 'password') {
                field.type = 'text';
                btn.setAttribute('aria-pressed', 'true');
                btn.setAttribute('aria-label', 'Hide password');
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                btn.setAttribute('aria-pressed', 'false');
                btn.setAttribute('aria-label', 'Show password');
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelector('[data-toggle-modal-password]')?.addEventListener('click', function () {
                toggleModalPassword(this);
            });

            const loginModalEl = document.getElementById('loginModal');
            if (loginModalEl) {
                let loginModalTrigger = null;
                const emailField = loginModalEl.querySelector('input[name="email"]');
                loginModalEl.addEventListener('show.bs.modal', function (event) {
                    loginModalTrigger = event.relatedTarget instanceof HTMLElement ? event.relatedTarget : document.activeElement;
                });
                loginModalEl.addEventListener('shown.bs.modal', function () {
                    emailField?.focus({ preventScroll: true });
                });
                loginModalEl.addEventListener('hidden.bs.modal', function () {
                    if (loginModalTrigger instanceof HTMLElement && loginModalTrigger.isConnected) {
                        loginModalTrigger.focus({ preventScroll: true });
                    }
                    loginModalTrigger = null;
                });
                loginModalEl.addEventListener('show.bs.modal', function () {
                    const navCollapse = document.getElementById('navbarNav');
                    if (navCollapse && navCollapse.classList.contains('show') && window.bootstrap) {
                        bootstrap.Collapse.getOrCreateInstance(navCollapse).hide();
                    }
                });
            }

            const hasErrors = @json($errors->any());
            if (hasErrors && loginModalEl && window.bootstrap) {
                new bootstrap.Modal(loginModalEl).show();
            }
        });
    </script>
    @endguest
    @stack('scripts')
</body>
</html>
