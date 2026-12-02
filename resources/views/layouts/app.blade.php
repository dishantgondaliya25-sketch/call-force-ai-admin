<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Laravel') }}</title>

    <link rel="dns-prefetch" href="//fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=Nunito" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- DataTables -->
    <link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <!-- Toastr -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet">

    @auth
        <style>
            * { font-family: 'Inter', sans-serif; }

            :root {
                --sidebar-width: 250px;
                --sidebar-bg: #1b2a3b;
                --sidebar-hover: #243447;
                --sidebar-active: #2e4a6e;
                --sidebar-text: #a8bdd0;
                --sidebar-text-active: #ffffff;
                --header-bg: #ffffff;
                --header-height: 60px;
                --accent: #3b82f6;
                --accent-dark: #2563eb;
                --body-bg: #f0f4f8;
                --border-color: #e2e8f0;
            }

            body {
                background: var(--body-bg);
                overflow-x: hidden;
            }

            /* ── Sidebar ── */
            #sidebar {
                position: fixed;
                top: 0; left: 0;
                width: var(--sidebar-width);
                height: 100vh;
                background: var(--sidebar-bg);
                z-index: 1000;
                display: flex;
                flex-direction: column;
                transition: transform .25s ease;
                overflow-y: auto;
            }

            .sidebar-brand {
                height: var(--header-height);
                display: flex;
                align-items: center;
                padding: 0 20px;
                border-bottom: 1px solid rgba(255,255,255,.07);
                flex-shrink: 0;
            }

            .sidebar-brand span {
                font-size: 1.1rem;
                font-weight: 700;
                color: #fff;
                letter-spacing: .4px;
            }

            .sidebar-brand .brand-icon {
                width: 32px; height: 32px;
                background: var(--accent);
                border-radius: 8px;
                display: flex; align-items: center; justify-content: center;
                margin-right: 10px;
                flex-shrink: 0;
            }

            .sidebar-nav { padding: 14px 0; flex: 1; }

            .nav-section-title {
                font-size: .65rem;
                font-weight: 600;
                color: #5a7a96;
                text-transform: uppercase;
                letter-spacing: 1.2px;
                padding: 10px 20px 6px;
            }

            .sidebar-nav .nav-link {
                display: flex;
                align-items: center;
                padding: 9px 20px;
                color: var(--sidebar-text);
                font-size: .875rem;
                font-weight: 400;
                text-decoration: none;
                border-left: 3px solid transparent;
                transition: all .18s ease;
                margin: 1px 0;
            }

            .sidebar-nav .nav-link i {
                font-size: 1rem;
                width: 22px;
                margin-right: 10px;
                flex-shrink: 0;
            }

            .sidebar-nav .nav-link:hover {
                background: var(--sidebar-hover);
                color: #fff;
                border-left-color: rgba(59,130,246,.5);
            }

            .sidebar-nav .nav-link.active {
                background: var(--sidebar-active);
                color: var(--sidebar-text-active);
                border-left-color: var(--accent);
                font-weight: 500;
            }

            /* ── Header ── */
            #header {
                position: fixed;
                top: 0;
                left: var(--sidebar-width);
                right: 0;
                height: var(--header-height);
                background: var(--header-bg);
                border-bottom: 1px solid var(--border-color);
                z-index: 999;
                display: flex;
                align-items: center;
                padding: 0 24px;
                box-shadow: 0 1px 4px rgba(0,0,0,.06);
            }

            .header-toggle {
                background: none;border: none;
                color: #64748b;
                font-size: 1.2rem;
                padding: 4px 8px;
                border-radius: 6px;
                cursor: pointer;
                margin-right: 12px;
            }
            .header-toggle:hover { background: #f1f5f9; }

            .header-title {
                font-size: .95rem;
                font-weight: 600;
                color: #1e293b;
            }

            .header-right { margin-left: auto; display: flex; align-items: center; gap: 8px; }

            .header-avatar {
                width: 34px; height: 34px;
                background: var(--accent);
                border-radius: 50%;
                display: flex; align-items: center; justify-content: center;
                color: #fff;
                font-size: .8rem;
                font-weight: 600;
            }

            .dropdown-toggle::after { display: none; }

            /* ── Main Content ── */
            #main-wrapper {
                margin-left: var(--sidebar-width);
                padding-top: var(--header-height);
                min-height: 100vh;
                display: flex;
                flex-direction: column;
            }

            #main-content {
                flex: 1;
                padding: 28px 28px 0;
            }

            /* ── Footer ── */
            #main-footer {
                margin-left: 0;
                padding: 16px 28px;
                margin-top: 24px;
                border-top: 1px solid var(--border-color);
                font-size: .78rem;
                color: #94a3b8;
                text-align: center;
                background: #fff;
            }

            /* ── Sidebar collapsed ── */
            body.sidebar-collapsed #sidebar { transform: translateX(-100%); }
            body.sidebar-collapsed #header { left: 0; }
            body.sidebar-collapsed #main-wrapper { margin-left: 0; }

            /* ── Responsive ── */
            @media (max-width: 991px) {
                #sidebar { transform: translateX(-100%); }
                #header { left: 0; }
                #main-wrapper { margin-left: 0; }
                body.sidebar-open #sidebar { transform: translateX(0); }
                .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.35); z-index: 999; }
                body.sidebar-open .sidebar-overlay { display: block; }
            }

            /* ── Card tweaks ── */
            .card { border: 1px solid var(--border-color); box-shadow: 0 1px 3px rgba(0,0,0,.04); border-radius: 10px; }
            .card-header { background: #fff; border-bottom: 1px solid var(--border-color); font-weight: 600; font-size: .9rem; color: #1e293b; padding: 14px 20px; border-radius: 10px 10px 0 0 !important; }
            .card-body { padding: 20px; }

            .page-title { font-size: 1.2rem; font-weight: 700; color: #1e293b; margin-bottom: 20px; }
        </style>
    @endauth
</head>
<body>

@auth
    {{-- Sidebar --}}
    <aside id="sidebar">
        <div class="sidebar-brand">
            <div class="brand-icon"><i class="bi bi-grid-fill text-white" style="font-size:.9rem;"></i></div>
            <span>AI Prompt Studio</span>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-title">Main</div>

            <a href="{{ route('home') }}"
               class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>

            <a href="#"
               class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                <i class="bi bi-people"></i> Users
            </a>
        </nav>
    </aside>

    {{-- Sidebar overlay (mobile) --}}
    <div class="sidebar-overlay" onclick="toggleSidebar()"></div>

    {{-- Header --}}
    <header id="header">
        <button class="header-toggle" onclick="toggleSidebar()">
            <i class="bi bi-list"></i>
        </button>
        <span class="header-title">@yield('page-title', 'Dashboard')</span>

        <div class="header-right">
            <div class="dropdown">
                <button class="btn d-flex align-items-center gap-2 p-1 pe-2 rounded-pill border"
                        style="font-size:.85rem;color:#374151;border-color:#e2e8f0!important;"
                        data-bs-toggle="dropdown">
                    <div class="header-avatar">
                        {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
                    </div>
                    <span class="d-none d-sm-inline" style="font-weight:500;">{{ Auth::user()->name }}</span>
                    <i class="bi bi-chevron-down" style="font-size:.7rem;color:#9ca3af;"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 mt-1" style="min-width:180px;border-radius:10px;border:1px solid #e2e8f0!important;">
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2" href="{{ route('logout') }}"
                           onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                            <i class="bi bi-box-arrow-right text-danger"></i>
                            <span>Logout</span>
                        </a>
                        <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">@csrf</form>
                    </li>
                </ul>
            </div>
        </div>
    </header>

    {{-- Main Wrapper --}}
    <div id="main-wrapper">
        <main id="main-content">
            @if(session('success'))
                <script>document.addEventListener('DOMContentLoaded',()=>toastr.success("{{ session('success') }}"))</script>
            @endif
            @if(session('error'))
                <script>document.addEventListener('DOMContentLoaded',()=>toastr.error("{{ session('error') }}"))</script>
            @endif
            @if(session('warning'))
                <script>document.addEventListener('DOMContentLoaded',()=>toastr.warning("{{ session('warning') }}"))</script>
            @endif
            @if(session('info'))
                <script>document.addEventListener('DOMContentLoaded',()=>toastr.info("{{ session('info') }}"))</script>
            @endif

            @yield('content')
        </main>

        <footer id="main-footer">
            &copy; {{ date('Y') }} {{ config('app.name', 'Laravel') }}. All rights reserved.
        </footer>
    </div>

@else
    {{-- Guest layout (unchanged) --}}
    <div id="app">
        <nav class="navbar navbar-expand-md navbar-light bg-white shadow-sm">
            <div class="container">
                <a class="navbar-brand" href="{{ url('/') }}">
                    {{ config('app.name', 'Laravel') }}
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent"
                        aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <div class="collapse navbar-collapse" id="navbarSupportedContent">
                    <ul class="navbar-nav me-auto"></ul>
                    <ul class="navbar-nav ms-auto">
                        @if (Route::has('login'))
                            <li class="nav-item">
                                <a class="nav-link" href="{{ route('login') }}">{{ __('Login') }}</a>
                            </li>
                        @endif
                        @if (Route::has('register'))
                            <li class="nav-item">
                                <a class="nav-link" href="{{ route('register') }}">{{ __('Register') }}</a>
                            </li>
                        @endif
                    </ul>
                </div>
            </div>
        </nav>

        <main class="py-4">
            @yield('content')
        </main>
    </div>
@endauth

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- DataTables -->
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<!-- Toastr -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

<script>
    toastr.options = {
        closeButton: true,
        progressBar: true,
        positionClass: 'toast-top-right',
        timeOut: 4000
    };

    function toggleSidebar() {
        if (window.innerWidth < 992) {
            document.body.classList.toggle('sidebar-open');
        } else {
            document.body.classList.toggle('sidebar-collapsed');
        }
    }
</script>

@stack('scripts')
</body>
</html>
