<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | مشوار</title>
    <style>
        /* The colours of resources/css/app.css, written out because this page also has to work when the built files don't */
        :root { color-scheme: light dark; --ground: #F3F7F6; --ink: #10292B; --soft: #4A6264; --road: #0B5C57; --on-road: #FFFFFF; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            padding: 20vh 1rem 1rem;
            font-family: system-ui, -apple-system, "Segoe UI", Tahoma, Arial, sans-serif;
            background: var(--ground);
            color: var(--ink);
        }
        main { max-width: 30rem; margin: 0 auto; }
        .code {
            margin: 0;
            font-size: 4rem;
            font-weight: 800;
            line-height: 1;
            color: var(--road);
        }
        h1 { margin: 1rem 0 0.5rem; font-size: 1.75rem; }
        p { margin: 0; line-height: 1.7; color: var(--soft); }
        a {
            display: inline-block;
            margin-top: 1.5rem;
            padding: 0.75rem 1.25rem;
            border-radius: 12px;
            background: var(--road);
            color: var(--on-road);
            font-weight: 700;
            text-decoration: none;
        }
        @media (prefers-color-scheme: dark) {
            :root { --ground: #0D1D20; --ink: #E9F2F1; --soft: #A5BBBB; --road: #7CD9CC; --on-road: #0A2426; }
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
