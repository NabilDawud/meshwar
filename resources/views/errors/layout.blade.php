<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | مشوار</title>
    <style>
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            font-family: system-ui, -apple-system, "Segoe UI", Tahoma, Arial, sans-serif;
            background: #f8fafc;
            color: #0f172a;
            text-align: center;
        }
        main { max-width: 32rem; }
        .code {
            margin: 0;
            font-size: 4rem;
            font-weight: 800;
            line-height: 1;
            color: #0f766e;
        }
        h1 { margin: 1rem 0 0.5rem; font-size: 1.75rem; }
        p { margin: 0; line-height: 1.9; color: #475569; }
        a {
            display: inline-block;
            margin-top: 1.5rem;
            padding: 0.625rem 1.25rem;
            border-radius: 9999px;
            background: #0f766e;
            color: #fff;
            font-weight: 700;
            text-decoration: none;
        }
        a:hover, a:focus-visible { background: #115e59; }
        @media (prefers-color-scheme: dark) {
            body { background: #020617; color: #f1f5f9; }
            p { color: #cbd5e1; }
        }
    </style>
</head>
<body>
    <main>
        <p class="code" aria-hidden="true">@yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a href="{{ url('/') }}">العودة إلى الصفحة الرئيسية</a>
    </main>
</body>
</html>
