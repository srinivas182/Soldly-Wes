<!DOCTYPE html>
<html lang="en-AU">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{ app(\App\Domain\Marketing\Seo\Seo::class)->tags() }}

        {{-- Start the main font download straight away (it is the largest text on every page). --}}
        @php($font = rescue(fn () => Vite::asset('node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2'), '', false))
        @if ($font)
            <link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>
        @endif

        {{-- Installable web app, so buyers can get instant alerts on their phone (Sprint 9.2). --}}
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#10241f">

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
