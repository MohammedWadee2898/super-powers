<!DOCTYPE html>
{{-- Super Powers' one look, the same for every company: the data-ui-* choices app.css draws (glass surfaces are the default). --}}
<html lang="ar" dir="rtl" data-surface="glass" data-ui-table-variant="default" data-ui-motion-style="standard" data-ui-navigation="topbar" data-ui-nav-style="solid" data-ui-width="wide" data-ui-background="graphite" data-ui-radius="rounded" data-ui-buttons="gradient" data-ui-cards="elevated" data-ui-tables="boxed" data-ui-table-header="plain" data-ui-density="comfortable" data-ui-table-toolbar="card" data-ui-search-style="default" data-ui-inputs="outlined" data-ui-input-focus="ring" data-ui-checkboxes="square" data-ui-switches="pill" data-ui-badges="soft" data-ui-page-title="plain" data-ui-text-size="normal" data-ui-body-font="zain" data-ui-heading-font="zain" data-ui-motion="full" data-ui-button-hover="brighten" data-ui-button-press="sink" data-ui-button-size="regular" data-ui-card-hover="none" data-ui-row-hover="tint" data-ui-focus-ring="brand" data-ui-nav-highlight="pill">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title inertia>{{ config('app.name', 'Laravel') }}</title>
        <link rel="icon" href="{{ app(\App\Support\Platform\PlatformIdentity::class)->forPage()['logos']['icon'] }}">

        <!-- The faces every page shows at once (Zain for text, titles and figures; Alexandria for the company's name)
             load before the first paint, so text doesn't change width and move the page when a face arrives. -->
        <link rel="preload" href="{{ Vite::asset('resources/fonts/zain-arabic-400.woff2') }}" as="font" type="font/woff2" crossorigin>
        <link rel="preload" href="{{ Vite::asset('resources/fonts/zain-arabic-700.woff2') }}" as="font" type="font/woff2" crossorigin>
        <link rel="preload" href="{{ Vite::asset('resources/fonts/zain-arabic-800.woff2') }}" as="font" type="font/woff2" crossorigin>
        <link rel="preload" href="{{ Vite::asset('resources/fonts/zain-latin-700.woff2') }}" as="font" type="font/woff2" crossorigin>
        <link rel="preload" href="{{ Vite::asset('resources/fonts/alexandria-arabic.woff2') }}" as="font" type="font/woff2" crossorigin>

        <!-- Theme, solid or glass surfaces, table density and the side bar's width: apply the saved choices before the page paints, so there is no flash. -->
        <script nonce="{{ Vite::cspNonce() }}">
            try {
                const theme = localStorage.getItem('theme');
                if (theme === 'dark' || (theme === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.classList.add('dark');
                }
                // Glass is the design's surface; only a saved «solid» turns it off.
                if (localStorage.getItem('surface') === 'solid') {
                    delete document.documentElement.dataset.surface;
                }
                // The density chosen in this browser, else the comfortable one (data-ui-density).
                // The side bar wide (the default) or a compact rail, as last chosen (AppSidebar.jsx).
                document.documentElement.dataset.side = localStorage.getItem('side') === 'rail' ? 'rail' : 'wide';
                if ((localStorage.getItem('table-density') ?? document.documentElement.dataset.uiDensity) === 'compact') {
                    document.documentElement.dataset.tableDensity = 'compact';
                }
            } catch (e) {}
        </script>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.jsx'])

        @inertiaHead
    </head>
    <body class="font-sans antialiased bg-gray-50 text-gray-900">
        @inertia
    </body>
</html>
