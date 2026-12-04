<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#ffffff">
    <meta property="og:image" content="{{ url('/brand/og-image.png') }}">
    <title inertia>{{ config('app.name') }}</title>
    <link rel="icon" href="/brand/minerva-icon-32.png" sizes="32x32" type="image/png">
    <link rel="icon" href="/brand/minerva-logo.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/brand/minerva-apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">
    {{-- El tema se decide antes del primer pintado: si se hiciera desde JS, la
         pagina apareceria un instante en el tema contrario. --}}
    <script>
        (function () {
            var stored = null;
            try { stored = localStorage.getItem('nubicta.theme'); } catch (e) {}
            var theme = (stored === 'dark' || stored === 'light')
                ? stored
                : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            var root = document.documentElement;
            root.classList.remove('dark', 'light');
            root.classList.add(theme);
            var meta = document.querySelector('meta[name="theme-color"]');
            if (meta) meta.setAttribute('content', theme === 'dark' ? '#020617' : '#ffffff');
        })();
    </script>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
