<!doctype html>
<html lang="es" class="layout-menu-fixed layout-compact" data-assets-path="{{ asset('assets').'/' }}" dir="ltr" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Sistema Institucional de Gestión Académica del Instituto San Luis">
    <title>{{ $title ?? 'Panel' }} | Instituto San Luis</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-san-luis-mark.svg') }}">
    <script>
        (() => {
            try {
                const preferred = localStorage.getItem('sanluis-theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-bs-theme', preferred);
            } catch (_) {}
        })();
    </script>
    @vite(['resources/css/app.scss', 'resources/js/app.js'])
</head>
<body>
    @php
        $currentUser = \Illuminate\Support\Facades\Auth::user();
        $currentRole = $currentUser?->rol?->nombre_rol ?? 'Invitado';
        $authorization = app(\App\Services\AutorizacionAcademicaService::class);
        $menuSections = [];
        foreach (config('modulos.items', []) as $slug => $item) {
            if ($authorization->can($currentUser, $slug, 'view')) {
                $menuSections[$item['group']][] = [$slug, $item['title'], $item['icon']];
            }
        }
        $initials = collect(explode(' ', $currentUser?->nombre_usuario ?? 'SL'))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->join('');
    @endphp

    <a class="skip-link" href="#main-content">Saltar al contenido</a>
    <div class="layout-wrapper layout-content-navbar">
        <div class="layout-container">
            <aside id="layout-menu" class="layout-menu menu-vertical menu" aria-label="Navegación principal">
                <div class="app-brand demo">
                    <a href="{{ route('dashboard') }}" class="app-brand-link" aria-label="Ir al resumen">
                        <span class="app-brand-text demo menu-text fw-bold ms-2 academic-brand">
                            <img src="{{ asset('images/logo-san-luis.svg') }}" alt="Instituto San Luis" class="brand-logo">
                        </span>
                    </a>
                    <button type="button" class="layout-menu-toggle menu-link text-large ms-auto d-block d-xl-none border-0 bg-transparent" aria-label="Cerrar menú">
                        <i class="bx bx-chevron-left bx-sm"></i>
                    </button>
                </div>
                <div class="menu-divider mt-0"></div>
                <div class="sidebar-context mx-3 mb-2">
                    <span class="status-dot" aria-hidden="true"></span>
                    <span>Sesión segura</span>
                    <strong>{{ $currentRole }}</strong>
                </div>
                <ul class="menu-inner py-1">
                    <li class="menu-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                        <a href="{{ route('dashboard') }}" class="menu-link">
                            <i class="menu-icon tf-icons bx bx-home-circle"></i><span>Resumen</span>
                        </a>
                    </li>
                    @foreach ($menuSections as $sectionTitle => $items)
                        <li class="menu-header small text-uppercase"><span class="menu-header-text">{{ $sectionTitle }}</span></li>
                        @foreach ($items as [$slug, $label, $icon])
                            <li class="menu-item {{ request()->route('module') === $slug ? 'active' : '' }}">
                                <a href="{{ route('modules.show', $slug) }}" class="menu-link">
                                    <i class="menu-icon tf-icons bx {{ $icon }}"></i><span>{{ $label }}</span>
                                </a>
                            </li>
                        @endforeach
                    @endforeach
                </ul>
            </aside>

            <div class="layout-page">
                <nav class="layout-navbar container-xxl navbar navbar-expand-xl navbar-detached align-items-center" aria-label="Barra superior">
                    <button type="button" class="layout-menu-toggle navbar-toggler border-0 px-0 me-3 d-xl-none" aria-label="Abrir menú">
                        <i class="bx bx-menu bx-sm"></i>
                    </button>
                    <div class="navbar-nav-right d-flex align-items-center w-100">
                        <div class="page-context d-none d-md-flex align-items-center gap-2">
                            <span class="page-context-icon"><i class="bx {{ $definition['icon'] ?? 'bx-grid-alt' }}"></i></span>
                            <div>
                                <small>Instituto San Luis</small>
                                <span>{{ $title ?? 'Panel principal' }}</span>
                            </div>
                        </div>
                        <ul class="navbar-nav flex-row align-items-center ms-auto">
                            <li class="nav-item me-2">
                                <button type="button" class="theme-switch-pill" data-theme-toggle aria-label="Cambiar tema">
                                    <i class="bx bx-moon theme-icon"></i><span class="theme-text d-none d-sm-inline">Modo oscuro</span>
                                </button>
                            </li>
                            <li class="nav-item navbar-dropdown dropdown-user dropdown">
                                <button class="nav-link dropdown-toggle hide-arrow border-0 bg-transparent" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menú de usuario">
                                    <span class="avatar avatar-online"><span class="avatar-initial rounded-circle">{{ $initials ?: 'SL' }}</span></span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li class="px-3 py-2">
                                        <strong class="d-block">{{ $currentUser?->nombre_usuario ?? 'Usuario' }}</strong>
                                        <small class="text-muted">{{ $currentRole }}</small>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <form method="POST" action="{{ route('logout') }}">
                                            @csrf
                                            <button class="dropdown-item text-danger" type="submit"><i class="bx bx-log-out me-2"></i>Cerrar sesión</button>
                                        </form>
                                    </li>
                                </ul>
                            </li>
                        </ul>
                    </div>
                </nav>

                <div class="content-wrapper">
                    <main id="main-content" class="container-xxl flex-grow-1 container-p-y" tabindex="-1">
                        <header class="page-heading mb-4">
                            <div>
                                <span class="eyebrow">{{ $currentRole }} · Gestión institucional</span>
                                <h1>{{ $title ?? 'Panel principal' }}</h1>
                                <p>{{ $subtitle ?? 'Gestión académica, seguimiento y servicios estudiantiles' }}</p>
                            </div>
                            <div class="page-heading-mark" aria-hidden="true"><i class="bx {{ $definition['icon'] ?? 'bx-grid-alt' }}"></i></div>
                        </header>
                        @if (session('aviso'))
                            <div class="alert alert-warning d-flex align-items-center" role="alert"><i class="bx bx-time-five me-2 fs-5"></i><div>{{ session('aviso') }}</div></div>
                        @endif
                        @yield('content')
                    </main>
                    <footer class="content-footer footer">
                        <div class="container-xxl d-flex flex-wrap justify-content-between align-items-center py-3 gap-2">
                            <span>© {{ date('Y') }} Instituto San Luis</span>
                            <span class="text-muted small"><i class="bx bx-shield-quarter me-1"></i>Acceso protegido y auditable</span>
                        </div>
                    </footer>
                </div>
            </div>
        </div>
        <div class="layout-overlay layout-menu-toggle"></div>
    </div>
</body>
</html>
