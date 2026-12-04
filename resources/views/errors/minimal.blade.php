<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#f8fafc">

        <title>@yield('title')</title>

        {{-- Mismo criterio que resources/views/app.blade.php: el tema se aplica
             antes del primer pintado leyendo localStorage. Se repite aca porque
             las paginas de error no cargan el bundle de Vite (tienen que
             funcionar aunque falten los assets compilados). --}}
        <script>
            (function () {
                try {
                    var saved = localStorage.getItem('nubicta.theme');
                    var dark = saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    if (dark) document.documentElement.classList.add('dark');
                } catch (e) {}
            })();
        </script>

        <style>
            :root {
                color-scheme: light;
                --canvas: #f8fafc;
                --ink: #0f172a;
                --ink-soft: #334155;
                --muted: #64748b;
                --line: #e2e8f0;
                --primary: #0f766e;
            }
            :root.dark {
                color-scheme: dark;
                --canvas: #020617;
                --ink: #f8fafc;
                --ink-soft: #cbd5e1;
                --muted: #94a3b8;
                --line: #1e293b;
                --primary: #2dd4bf;
            }
            * { box-sizing: border-box; }
            html, body { height: 100%; margin: 0; }
            body {
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 24px;
                background: var(--canvas);
                color: var(--ink);
                font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
                -webkit-font-smoothing: antialiased;
            }
            .panel {
                display: flex;
                align-items: center;
                gap: 18px;
                max-width: 36rem;
                padding: 26px 30px;
                border: 1px solid var(--line);
                border-radius: 14px;
                background: var(--canvas);
            }
            .code {
                margin: 0;
                padding-right: 18px;
                border-right: 1px solid var(--line);
                color: var(--primary);
                font-size: 28px;
                font-weight: 800;
                line-height: 1;
                letter-spacing: -.01em;
            }
            .message { margin: 0; font-size: 15px; font-weight: 600; color: var(--ink); }
            .hint { margin: 4px 0 0; font-size: 13px; color: var(--muted); }
            .back { display: inline-block; margin-top: 10px; font-size: 13px; color: var(--primary); text-decoration: none; }
            .back:hover { text-decoration: underline; }
        </style>
    </head>
    <body>
        <main class="panel" role="main">
            <h1 class="code">@yield('code')</h1>
            <div>
                <p class="message">@yield('message')</p>
                <p class="hint">La pagina que buscas no esta disponible.</p>
                <a class="back" href="{{ url('/') }}">Volver al inicio</a>
            </div>
        </main>
    </body>
</html>
