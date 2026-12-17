<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $message }}</title>
    <style>
        :root { color-scheme: light dark; --bg: #f4f6fa; --card: #ffffff; --ink: #14213D; --muted: #5b6478; --accent: #F5A524; }
        @media (prefers-color-scheme: dark) { :root { --bg: #0d1526; --card: #14213D; --ink: #f4f6fa; --muted: #b8c0d4; } }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; box-sizing: border-box; background: var(--bg); color: var(--ink); font-family: system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; }
        main { max-width: 420px; width: 100%; background: var(--card); border-radius: 22px; padding: 32px 24px; text-align: center; box-shadow: 0 12px 40px rgba(20, 33, 61, .12); border-top: 4px solid var(--accent); }
        h1 { font-size: 1.35rem; margin: 0 0 12px; }
        p { margin: 0; color: var(--muted); line-height: 1.7; }
    </style>
</head>
<body>
    <main>
        <h1>{{ $message }}</h1>
        <p>{{ __('We are restoring the service. Try again shortly; if it continues, contact the company\'s management.') }}</p>
    </main>
</body>
</html>
