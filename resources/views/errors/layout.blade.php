{{-- Sprint 58.2 (owner, 23 Dec 2026): error pages in the product's look, in plain words, with a way back. --}}
<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ \App\Support\Brand::name() }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f6f4ef; color: #10241f;
            font-family: "Inter", "Segoe UI", Arial, sans-serif; padding: 24px; box-sizing: border-box; }
        main { max-width: 480px; background: #fff; border: 1px solid #e7e3da; border-radius: 20px; padding: 32px; }
        p.code { margin: 0; color: #5a6661; font-size: 14px; font-weight: 600; }
        h1 { margin: 6px 0 10px; font-size: 24px; }
        p { line-height: 1.55; color: #3d4a45; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 22px; }
        a { display: inline-flex; align-items: center; min-height: 42px; padding: 0 16px; border-radius: 12px; font-weight: 600;
            text-decoration: none; border: 1px solid #e7e3da; color: #10241f; background: #fff; }
        a.primary { background: #1f5c4a; border-color: #1f5c4a; color: #fff; }
        a:focus-visible { outline: 3px solid #1f5c4a; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <p class="code">Error @yield('code')</p>
    <h1>@yield('title')</h1>
    <p>@yield('message')</p>
    <div class="actions">
        <a class="primary" href="{{ auth()->check() ? url('/dashboard') : url('/') }}">{{ auth()->check() ? 'Back to your dashboard' : 'Go to the home page' }}</a>
        <a href="javascript:history.back()">Go back</a>
    </div>
</main>
</body>
</html>
