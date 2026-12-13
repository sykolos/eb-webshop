<!doctype html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · Electro Business</title>
    <style>
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f5f6f8;color:#1c2430}
        .box{max-width:480px;margin:24px;padding:40px 32px;background:#fff;border-radius:16px;box-shadow:0 8px 30px rgba(0,0,0,.06);text-align:center}
        .code{font-size:13px;letter-spacing:.12em;color:#6b7785;text-transform:uppercase}
        h1{font-size:24px;margin:12px 0}
        p{line-height:1.6;color:#4a5562;margin:0 0 24px}
        a{display:inline-block;padding:12px 22px;border-radius:10px;background:#1c2430;color:#fff;text-decoration:none;font-weight:600}
    </style>
</head>
<body>
    <main class="box">
        <div class="code">Electro Business · @yield('code')</div>
        <h1>@yield('heading')</h1>
        <p>@yield('message')</p>
        @hasSection('hide_home')@else<a href="/">Vissza a főoldalra</a>@endif
    </main>
</body>
</html>
