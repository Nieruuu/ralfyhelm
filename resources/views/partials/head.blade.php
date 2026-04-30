<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title . ' - ' . config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico?v=20260430b" sizes="32x32 48x48">
<link rel="icon" href="/images/rafly-app-icon-192.png?v=20260430d" type="image/png" sizes="192x192">
<link rel="icon" href="/images/rafly-app-icon-512.png?v=20260430d" type="image/png" sizes="512x512">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=20260430d">
<link rel="manifest" href="/site.webmanifest?v=20260430d">
<meta name="theme-color" content="#2563eb">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Rafly Helm">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Ubuntu:wght@400;500;700&display=swap" rel="stylesheet">

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
