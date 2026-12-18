<!DOCTYPE html>
<html lang="en-AU">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light">

        {{ app(\App\Domain\Marketing\Seo\Seo::class)->tags() }}

        {{-- Start the main font download straight away (it is the largest text on every page). --}}
        @php($font = rescue(fn () => Vite::asset('node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2'), '', false))
        @if ($font)
            <link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>
        @endif

        {{-- Installable web app, so buyers can get instant alerts on their phone (Sprint 9.2). --}}
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#1f5c4a">
        {{-- Brand icons (Sprint 19.2): browser tab, phones and pinned shortcuts. --}}
        @php($siteFavicon = rescue(fn () => ($site = app(\App\Domain\Site\SitePages::class)->siteFor(request())) !== null ? (app(\App\Domain\Site\SiteBuilder::class)->liveTheme($site)['favicon_url'] ?? null) : null, null, false))
        @if ($siteFavicon)
            {{-- A favicon uploaded in the website builder (Sprint 19.4). --}}
            <link rel="icon" href="{{ $siteFavicon }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="48x48">
            <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @endif
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
        {{-- Fallback title only when server-side rendering did not run (it renders the page's own title). --}}
        @if (empty($__inertiaSsrResponse))
            <title inertia>{{ app(\App\Domain\Marketing\Seo\SiteIdentity::class)->name() }}</title>
        @endif
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
