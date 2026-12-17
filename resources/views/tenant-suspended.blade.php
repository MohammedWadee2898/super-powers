<!DOCTYPE html>
<html lang="ar" dir="rtl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ $notice['headline'] }} — {{ $notice['company'] }}</title>
        <style>
            :root { color-scheme: light dark; --bg: #f5f6fa; --card: #fff; --ink: #14213d; --muted: #5b6475; --line: #e3e6ee; --warn: #8a5a00; --warn-bg: #fff4dc; --key: #14213d; --key-ink: #fff; }
            @media (prefers-color-scheme: dark) { :root { --bg: #0e1424; --card: #172036; --ink: #f1f3f8; --muted: #a9b2c6; --line: #2a3550; --warn: #f5a524; --warn-bg: #2b2412; --key: #f5a524; --key-ink: #14213d; } }
            * { box-sizing: border-box; }
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: var(--bg); color: var(--ink); font-family: system-ui, "Segoe UI", Tahoma, sans-serif; line-height: 1.7; }
            main { width: 100%; max-width: 520px; background: var(--card); border-radius: 22px; padding: 28px 24px; box-shadow: 0 10px 40px rgba(20, 33, 61, .12); }
            h1 { margin: 0 0 4px; font-size: 1.5rem; }
            .company { margin: 0 0 16px; color: var(--muted); font-weight: 600; }
            .reason { margin: 0 0 20px; padding: 12px 14px; border-radius: 14px; background: var(--warn-bg); color: var(--warn); font-weight: 600; }
            h2 { margin: 20px 0 8px; font-size: 1.05rem; }
            ol { margin: 0; padding-inline-start: 22px; color: var(--muted); }
            .contact { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
            .contact a { display: inline-block; padding: 10px 16px; border-radius: 12px; background: var(--key); color: var(--key-ink); font-weight: 700; text-decoration: none; }
            bdi { unicode-bidi: isolate; }
        </style>
    </head>
    <body>
        <main role="main">
            <h1>{{ $notice['headline'] }}</h1>
            <p class="company">{{ $notice['company'] }}</p>
            <p class="reason" role="alert">{{ $notice['reason'] }}</p>

            <h2>كيف تجدّد اشتراكك</h2>
            <ol>
                @foreach ($notice['steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>

            @if ($notice['contact']['phone'] || $notice['contact']['whatsapp'] || $notice['contact']['email'])
                <h2>تواصل مع إدارة المنصة</h2>
                <div class="contact">
                    @if ($notice['contact']['whatsapp'])
                        <a href="https://wa.me/{{ preg_replace('/\D+/', '', $notice['contact']['whatsapp']) }}" rel="noopener">واتساب <bdi dir="ltr">{{ $notice['contact']['whatsapp'] }}</bdi></a>
                    @endif
                    @if ($notice['contact']['phone'])
                        <a href="tel:{{ preg_replace('/[^\d+]/', '', $notice['contact']['phone']) }}">اتصال <bdi dir="ltr">{{ $notice['contact']['phone'] }}</bdi></a>
                    @endif
                    @if ($notice['contact']['email'])
                        <a href="mailto:{{ $notice['contact']['email'] }}"><bdi dir="ltr">{{ $notice['contact']['email'] }}</bdi></a>
                    @endif
                </div>
            @endif
        </main>
    </body>
</html>
