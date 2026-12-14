<!doctype html>
<html lang="es" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Acceso al Sistema Institucional del Instituto San Luis">
    <title>@yield('title', 'Acceso institucional') | Instituto San Luis</title>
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
<body class="auth-page">
    <main class="login-shell">
        <section class="login-showcase" aria-label="Presentación del sistema">
            <div class="login-showcase-grid" aria-hidden="true"></div>
            <div class="login-showcase-content">
                <img src="{{ asset('images/logo-san-luis.svg') }}" alt="Instituto San Luis" class="login-showcase-logo">
                <span class="login-kicker"><i class="bx bx-shield-quarter"></i> Plataforma académica segura</span>
                <h1>Tu comunidad educativa, conectada en un solo lugar.</h1>
                <p>Gestión académica, seguimiento del aprendizaje y servicios institucionales con acceso según tu rol.</p>
                <div class="login-features">
                    <div><i class="bx bx-check-circle"></i><span><strong>Información protegida</strong><small>Verificación en dos pasos y actividad auditable</small></span></div>
                    <div><i class="bx bx-book-open"></i><span><strong>Gestión ordenada</strong><small>Cursos, matrículas y evaluaciones conectados</small></span></div>
                    <div><i class="bx bx-user-check"></i><span><strong>Acceso personalizado</strong><small>Funciones precisas para cada perfil</small></span></div>
                </div>
            </div>
        </section>

        <section class="login-access">
            <div class="login-access-top">
                <button type="button" class="theme-switch-pill" data-theme-toggle aria-label="Cambiar tema"><i class="bx bx-moon theme-icon"></i><span class="theme-text">Modo oscuro</span></button>
            </div>
            <div class="login-panel">
                <div class="login-mobile-brand"><img src="{{ asset('images/logo-san-luis.svg') }}" alt="Instituto San Luis"></div>
                <div class="login-heading">
                    <span class="eyebrow">@yield('eyebrow')</span>
                    <h2>@yield('heading')</h2>
                    <p>@yield('intro')</p>
                </div>

                @if (session('aviso'))
                    <div class="alert alert-warning py-2" role="alert"><i class="bx bx-time-five"></i> {{ session('aviso') }}</div>
                @endif

                @if (session('status'))
                    <div class="alert alert-success py-2" role="status"><i class="bx bx-check-circle"></i> {{ session('status') }}</div>
                @endif

                @yield('content')

                <div class="login-security-note"><i class="bx bx-lock"></i><span>La sesión se cerrará automáticamente después del periodo de inactividad configurado.</span></div>
                <p class="login-footer">© {{ date('Y') }} Instituto San Luis</p>
            </div>
        </section>
    </main>
</body>
</html>
