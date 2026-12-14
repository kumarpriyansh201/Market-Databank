<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Market Databank')</title>
    <script nonce="@cspNonce">
        if (localStorage.getItem('darkMode') === 'true') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    </script>

    <!-- Fonts -->



    <!-- Bootstrap 5 -->


    <!-- Font Awesome -->


    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    <a href="#mainContent" class="skip-link">Skip to main content</a>
    @php($unreadNotificationCount = auth()->user()->unreadNotifications()->count())
    <div id="sidebarBackdrop" class="sidebar-backdrop" data-sidebar-close></div>
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar" aria-label="Sidebar Navigation">
        <div class="sidebar-brand">
            <div class="logo-icon"><i class="fas fa-chart-line"></i></div>
            <div>
                <h5>Market Databank</h5>
                <span>Data Platform</span>
            </div>
            <button type="button" class="sidebar-close" data-sidebar-close aria-label="Close navigation">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-label">Main</div>
            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <i class="fas fa-th-large"></i> Dashboard
            </a>

            @if(auth()->user()->isUser())
                <a href="{{ route('market-data.index') }}" class="nav-link {{ request()->routeIs('market-data.index') || request()->routeIs('market-data.show') ? 'active' : '' }}">
                    <i class="fas fa-compass"></i> Explore Data
                </a>
                <a href="{{ route('saved-datasets.index') }}" class="nav-link {{ request()->routeIs('saved-datasets.*') ? 'active' : '' }}">
                    <i class="fas fa-bookmark"></i> Saved Datasets
                </a>
                <a href="{{ route('reports.index') }}" class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}">
                    <i class="fas fa-file-alt"></i> Reports
                </a>
            @endif

            @if(auth()->user()->isContributor())
                <a href="{{ route('market-data.mine') }}" class="nav-link {{ request()->routeIs('market-data.mine') ? 'active' : '' }}">
                    <i class="fas fa-table-list"></i> My Datasets
                </a>
                <a href="{{ route('market-data.create') }}" class="nav-link {{ request()->routeIs('market-data.create') ? 'active' : '' }}">
                    <i class="fas fa-upload"></i> Upload Dataset
                </a>
                <a href="{{ route('market-data.import') }}" class="nav-link {{ request()->routeIs('market-data.import*') ? 'active' : '' }}">
                    <i class="fas fa-file-excel"></i> Bulk Import
                </a>
                <a href="{{ route('analytics') }}" class="nav-link {{ request()->routeIs('analytics*') ? 'active' : '' }}">
                    <i class="fas fa-chart-bar"></i> Analytics
                </a>
                <a href="{{ route('reports.index') }}" class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}">
                    <i class="fas fa-file-alt"></i> Reports
                </a>
            @endif

            @if(auth()->user()->isAdmin())
                <a href="{{ route('market-data.index') }}" class="nav-link {{ request()->routeIs('market-data.index') || request()->routeIs('market-data.show') ? 'active' : '' }}">
                    <i class="fas fa-database"></i> Market Data
                </a>
                <a href="{{ route('market-data.import') }}" class="nav-link {{ request()->routeIs('market-data.import*') ? 'active' : '' }}">
                    <i class="fas fa-file-excel"></i> Bulk Import
                </a>
                <a href="{{ route('reports.index') }}" class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}">
                    <i class="fas fa-file-alt"></i> Reports
                </a>
            @endif

            <div class="nav-label">Market Intelligence</div>
            <a href="{{ route('markets.index') }}" class="nav-link {{ request()->routeIs('markets.index') || request()->routeIs('markets.show') ? 'active' : '' }}">
                <i class="fas fa-broadcast-tower"></i> Live Markets
            </a>
            <a href="{{ route('markets.agriculture') }}" class="nav-link {{ request()->routeIs('markets.agriculture*') ? 'active' : '' }}">
                <i class="fas fa-seedling"></i> Indian Mandis
            </a>
            <a href="{{ route('news.index') }}" class="nav-link {{ request()->routeIs('news.*') ? 'active' : '' }}">
                <i class="fas fa-newspaper"></i> Market News
            </a>
            <a href="{{ route('watchlist.index') }}" class="nav-link {{ request()->routeIs('watchlist.*') ? 'active' : '' }}">
                <i class="fas fa-star"></i> Watchlist
            </a>
            <a href="{{ route('alerts.index') }}" class="nav-link {{ request()->routeIs('alerts.*') ? 'active' : '' }}">
                <i class="fas fa-bell"></i> Price Alerts
            </a>
            <a href="{{ route('ai.index') }}" class="nav-link {{ request()->routeIs('ai.*') ? 'active' : '' }}">
                <i class="fas fa-robot"></i> AI Assistant
            </a>

            @if(auth()->user()->isAdmin())
                <div class="nav-label">Administration</div>
                <a href="{{ route('admin.users') }}" class="nav-link {{ request()->routeIs('admin.users*') ? 'active' : '' }}">
                    <i class="fas fa-users-cog"></i> Users
                </a>
                <a href="{{ route('admin.approvals') }}" class="nav-link {{ request()->routeIs('admin.approvals*') ? 'active' : '' }}">
                    <i class="fas fa-check-double"></i> Approvals
                </a>
                <a href="{{ route('admin.categories') }}" class="nav-link {{ request()->routeIs('admin.categories*') ? 'active' : '' }}">
                    <i class="fas fa-tags"></i> Categories
                </a>
                <a href="{{ route('admin.products') }}" class="nav-link {{ request()->routeIs('admin.products*') ? 'active' : '' }}">
                    <i class="fas fa-boxes"></i> Products
                </a>
                <a href="{{ route('admin.locations') }}" class="nav-link {{ request()->routeIs('admin.locations*') ? 'active' : '' }}">
                    <i class="fas fa-map-marker-alt"></i> Locations
                </a>
                <a href="{{ route('admin.audit-logs') }}" class="nav-link {{ request()->routeIs('admin.audit-logs*') ? 'active' : '' }}">
                    <i class="fas fa-clipboard-list"></i> Audit Logs
                </a>
                <a href="{{ route('admin.providers') }}" class="nav-link {{ request()->routeIs('admin.providers*') ? 'active' : '' }}">
                    <i class="fas fa-plug"></i> Market Providers
                </a>
                <a href="{{ route('admin.ai') }}" class="nav-link {{ request()->routeIs('admin.ai*') ? 'active' : '' }}">
                    <i class="fas fa-brain"></i> AI Assistant Admin
                </a>
            @endif

            <div class="nav-label">Account</div>
            <a href="{{ route('profile') }}" class="nav-link {{ request()->routeIs('profile') ? 'active' : '' }}">
                <i class="fas fa-user-circle"></i> Profile
            </a>
            <a href="{{ route('notifications') }}" class="nav-link {{ request()->routeIs('notifications') ? 'active' : '' }}">
                <i class="fas fa-bell"></i> Notifications
                @if($unreadNotificationCount > 0)
                    <span class="badge bg-danger ms-auto" style="font-size:0.65rem">{{ $unreadNotificationCount }}</span>
                @endif
            </a>
            <form method="POST" action="{{ route('logout') }}" class="m-0">
                @csrf
                <button type="submit" class="nav-link">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </form>
        </nav>
    </aside>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
        <header class="top-navbar">
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="sidebar-toggle" data-sidebar-toggle aria-label="Toggle navigation" aria-controls="sidebar" aria-expanded="false">
                    <i class="fas fa-bars"></i>
                </button>
                <form class="search-box d-none d-md-block" method="GET" action="{{ route('market-data.index') }}">
                    <i class="fas fa-search"></i>
                    <input type="text" placeholder="Search market data..." id="globalSearch" name="search" value="{{ request('search') }}">
                    <button type="submit" aria-label="Search">
                        <i class="fas fa-arrow-right"></i>
                    </button>
                </form>
            </div>
            <div class="navbar-actions">
                <a href="{{ route('ai.index') }}" class="btn btn-sm btn-outline-modern d-none d-sm-inline-flex align-items-center gap-1" title="Open Market AI Assistant">
                    <i class="fas fa-robot text-primary"></i>
                    <span class="d-none d-lg-inline">AI Assistant</span>
                </a>
                <button type="button" id="darkModeToggle" class="notification-btn text-decoration-none" data-darkmode-toggle title="Toggle Dark Mode" aria-label="Toggle Dark Mode">
                    <i class="fas fa-moon"></i>
                </button>
                <a href="{{ route('notifications') }}" class="notification-btn text-decoration-none" aria-label="Notifications">
                    <i class="fas fa-bell"></i>
                    @if($unreadNotificationCount > 0)
                        <span class="notification-badge">{{ $unreadNotificationCount }}</span>
                    @endif
                </a>
                <div class="dropdown">
                    <button type="button" class="user-menu dropdown-toggle border-0 bg-transparent text-start" data-bs-toggle="dropdown" aria-expanded="false" aria-label="User menu">
                        <div class="user-avatar">
                            @if(auth()->user()->avatar)
                                <img src="{{ asset('storage/' . auth()->user()->avatar) }}" alt="{{ auth()->user()->name }}">
                            @else
                                {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                            @endif
                        </div>
                        <div class="d-none d-md-block">
                            <div style="font-size:0.85rem;font-weight:600;color:var(--gray-900)">{{ auth()->user()->name }}</div>
                            <div style="font-size:0.7rem;color:var(--gray-500)">{{ auth()->user()->roleLabel() }}</div>
                        </div>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="{{ route('profile') }}"><i class="fas fa-user me-2"></i>Profile</a></li>
                        <li><a class="dropdown-item" href="{{ route('notifications') }}"><i class="fas fa-bell me-2"></i>Notifications</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}" class="m-0">
                                @csrf
                                <button type="submit" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt me-2"></i>Logout</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main id="mainContent" class="page-content">
            @if(session('success'))
                <div class="alert alert-modern alert-success alert-dismissible fade show" role="alert" style="background:#d1fae5;color:#065f46;">
                    <i class="fas fa-check-circle"></i>
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-modern alert-danger alert-dismissible fade show" role="alert" style="background:#fee2e2;color:#991b1b;">
                    <i class="fas fa-exclamation-circle"></i>
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-modern alert-danger alert-dismissible fade show" role="alert" style="background:#fee2e2;color:#991b1b;">
                    <div>
                        <i class="fas fa-exclamation-triangle me-1"></i>
                        <ul class="mb-0 ps-3">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="app-footer">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>&copy; {{ date('Y') }} Market Databank &middot; Informational research only, not investment advice.</span>
                <div class="d-flex flex-wrap gap-3">
                    <a href="{{ route('markets.index') }}">Live Markets</a>
                    <a href="{{ route('markets.agriculture') }}">Indian Mandis</a>
                    <a href="{{ route('news.index') }}">Market News</a>
                    <a href="{{ route('about') }}">About</a>
                    <a href="{{ route('privacy') }}">Privacy</a>
                    <a href="{{ route('terms') }}">Terms</a>
                </div>
            </div>
        </footer>
    </div>

    @stack('modals')

    <!-- Bootstrap JS -->


    <!-- Chart.js -->


    <!-- Sidebar & Dark Mode Script -->
    <script nonce="@cspNonce">
        function openSidebar() {
            const sidebar = document.getElementById('sidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            const toggle = document.querySelector('.sidebar-toggle');
            sidebar?.classList.add('show');
            backdrop?.classList.add('show');
            toggle?.setAttribute('aria-expanded', 'true');
        }

        function closeSidebar() {
            const sidebar = document.getElementById('sidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            const toggle = document.querySelector('.sidebar-toggle');
            sidebar?.classList.remove('show');
            backdrop?.classList.remove('show');
            toggle?.setAttribute('aria-expanded', 'false');
        }

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            if (sidebar?.classList.contains('show')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeSidebar();
            }
        });

        document.addEventListener('click', function(e) {
            if (e.target.closest('[data-sidebar-toggle]')) {
                toggleSidebar();
                return;
            }
            if (e.target.closest('[data-sidebar-close]')) {
                closeSidebar();
                return;
            }
            if (e.target.closest('[data-darkmode-toggle]')) {
                toggleDarkMode();
                return;
            }
            const confirmBtn = e.target.closest('button[data-confirm], a[data-confirm]');
            if (confirmBtn && !window.confirm(confirmBtn.getAttribute('data-confirm') || 'Are you sure?')) {
                e.preventDefault();
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('form[data-confirm]');
            if (form && !window.confirm(form.getAttribute('data-confirm') || 'Are you sure?')) {
                e.preventDefault();
            }
        });

        // Initialize dark mode icon state on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateDarkModeIcon();
        });

        function toggleDarkMode() {
            const isDarkMode = document.documentElement.getAttribute('data-theme') === 'dark';

            if (isDarkMode) {
                document.documentElement.removeAttribute('data-theme');
                localStorage.setItem('darkMode', 'false');
            } else {
                document.documentElement.setAttribute('data-theme', 'dark');
                localStorage.setItem('darkMode', 'true');
            }

            updateDarkModeIcon();
            rethemeActiveCharts();
        }

        function rethemeActiveCharts() {
            if (typeof window.Chart === 'undefined' || !window.Chart.instances) return;
            const dark = document.documentElement.getAttribute('data-theme') === 'dark';
            const tickCol = dark ? '#cbd5e1' : '#524b40';
            const gridCol = dark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(17, 24, 39, 0.07)';
            Object.values(window.Chart.instances).forEach(chart => {
                if (!chart?.options) return;
                if (chart.options.plugins?.legend?.labels) {
                    chart.options.plugins.legend.labels.color = tickCol;
                }
                if (chart.options.scales) {
                    Object.values(chart.options.scales).forEach(scale => {
                        if (!scale) return;
                        scale.ticks = { ...(scale.ticks || {}), color: tickCol };
                        scale.grid = { ...(scale.grid || {}), color: gridCol };
                    });
                }
                chart.update('none');
            });
        }

        function updateDarkModeIcon() {
            const isDarkMode = document.documentElement.getAttribute('data-theme') === 'dark';
            const btn = document.getElementById('darkModeToggle');
            if (btn) {
                const icon = btn.querySelector('i');
                if (icon) {
                    icon.classList.remove('fa-sun', 'fa-moon');
                    icon.classList.add(isDarkMode ? 'fa-sun' : 'fa-moon');
                }
                btn.setAttribute('aria-pressed', isDarkMode ? 'true' : 'false');
                btn.setAttribute('title', isDarkMode ? 'Switch to Light Mode' : 'Switch to Dark Mode');
            }
        }
    </script>

    @stack('scripts')
</body>
</html>
