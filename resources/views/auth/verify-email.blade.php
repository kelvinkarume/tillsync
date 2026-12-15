<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>Verify your email · TillSync</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:24px;display:grid;place-items:center;background:#f6f9f7;color:#22352e;font:14px 'Segoe UI',sans-serif}.card{width:min(100%,430px);padding:36px 38px;background:#fff;border:1px solid #e7eeea;border-radius:14px;box-shadow:0 14px 40px #15372b0b}.brand{margin-bottom:26px;color:#176d59;font-size:21px;font-weight:750;letter-spacing:-.6px}.brand b{display:inline-grid;place-items:center;width:30px;height:30px;margin-right:7px;border-radius:9px;background:#16846b;color:#fff}.eyebrow{color:#92a29a;font-size:10px;font-weight:700;letter-spacing:1.2px}.card h1{margin:9px 0 7px;font-size:24px;letter-spacing:-.7px}.sub{margin:0 0 22px;color:#84938c;font-size:12px;line-height:1.6}.notice{margin:0 0 16px;padding:11px 12px;border-radius:7px;background:#eff7f3;color:#4f7565;font-size:11px;line-height:1.55}.alert{margin:0 0 16px;padding:10px 12px;border-radius:7px;background:#fff4ef;color:#a84938;font-size:11px}.submit{width:100%;height:43px;border:0;border-radius:7px;background:#167e66;color:#fff;font-weight:700;cursor:pointer}.logout{display:block;margin:18px auto 0;padding:0;border:0;background:none;color:#167b65;font:600 11px 'Segoe UI',sans-serif;cursor:pointer}
    </style>
</head>
<body>
    <main class="card">
        <div class="brand"><b>t</b>TillSync<span style="color:#1ba385">.</span></div>
        <div class="eyebrow">ONE QUICK STEP</div>
        <h1>Verify your email</h1>
        <p class="sub">Use the link we sent to <strong>{{ auth()->user()->email }}</strong> to verify your address and open your business workspace.</p>
        @if (session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="alert" role="alert">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('verification.send') }}">@csrf<button class="submit" type="submit">Send a new verification link</button></form>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="logout" type="submit">Sign out</button></form>
    </main>
</body>
</html>
