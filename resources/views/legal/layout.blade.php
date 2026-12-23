<!DOCTYPE html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.company_name') }}</title>
    <meta name="robots" content="index,follow">
    <style>
        :root { --wine: #780E22; --ink: #222; --muted: #6b6b6b; --line: #e8e0e2; --bg: #faf6f4; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: var(--bg); line-height: 1.65; }
        header { background: linear-gradient(135deg, #a3243f, #780e22 55%, #590a19); color: #fff; padding: 28px 20px 36px; }
        header .wrap, main .wrap, footer .wrap { max-width: 760px; margin: 0 auto; }
        header .brand { font-weight: 800; letter-spacing: -.5px; font-size: 1.4rem; }
        header h1 { margin: 14px 0 4px; font-size: 1.9rem; letter-spacing: -.5px; }
        header p { margin: 0; opacity: .85; }
        main { padding: 24px 20px 40px; }
        article { background: #fff; border: 1px solid var(--line); border-radius: 20px; padding: 26px 24px; }
        h2 { color: var(--wine); font-size: 1.15rem; margin: 28px 0 6px; }
        h2:first-child { margin-top: 0; }
        ul { padding-left: 1.2rem; }
        li { margin: 4px 0; }
        a { color: var(--wine); }
        nav.links { display: flex; gap: 14px; flex-wrap: wrap; margin: 0 0 16px; font-size: .95rem; }
        footer { padding: 0 20px 36px; color: var(--muted); font-size: .9rem; }
        table { border-collapse: collapse; width: 100%; font-size: .95rem; }
        th, td { border-bottom: 1px solid var(--line); text-align: left; padding: 8px 6px; vertical-align: top; }
        th { color: var(--wine); }
    </style>
</head>
<body>
<header>
    <div class="wrap">
        <div class="brand">Yafika</div>
        <h1>@yield('title')</h1>
        <p>Última actualização: {{ config('app.legal_updated_at') }}</p>
    </div>
</header>
<main>
    <div class="wrap">
        <nav class="links">
            <a href="{{ route('legal.privacy') }}">Política de privacidade</a>
            <a href="{{ route('legal.terms') }}">Termos e condições</a>
            <a href="{{ route('legal.delete-account') }}">Eliminar conta</a>
        </nav>
        <article>
            @yield('content')
        </article>
    </div>
</main>
<footer>
    <div class="wrap">
        {{ config('app.company_name') }} · Beira, Moçambique
        @if (config('app.support_email')) · <a href="mailto:{{ config('app.support_email') }}">{{ config('app.support_email') }}</a> @endif
    </div>
</footer>
</body>
</html>
