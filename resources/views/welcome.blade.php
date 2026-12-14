<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <style>
        body { font-family: system-ui, sans-serif; display: grid; place-items: center; min-height: 100vh; margin: 0; background: #f7f7f5; color: #1b1b18; }
        main { text-align: center; }
        h1 { margin: 0 0 .25rem; font-size: 2rem; }
        p { margin: 0; color: #5f5f58; }
    </style>
</head>
<body>
    <main>
        <h1>{{ config('app.name') }}</h1>
        <p>Fast. Reliable. Delivered.</p>
    </main>
</body>
</html>
