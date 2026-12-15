<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <meta name="theme-color" content="#f6f9f7"><title>Reset your password · TillSync</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:24px;display:grid;place-items:center;background:#f6f9f7;color:#22352e;font:14px 'Segoe UI',sans-serif}.card{width:min(100%,410px);padding:36px 38px;background:#fff;border:1px solid #e7eeea;border-radius:14px;box-shadow:0 14px 40px #15372b0b}.brand{margin-bottom:26px;color:#176d59;font-size:21px;font-weight:750;letter-spacing:-.6px}.brand b{display:inline-grid;place-items:center;width:30px;height:30px;margin-right:7px;border-radius:9px;background:#16846b;color:#fff}.eyebrow{color:#92a29a;font-size:10px;font-weight:700;letter-spacing:1.2px}.card h1{margin:9px 0 7px;font-size:24px;letter-spacing:-.7px}.sub{margin:0 0 22px;color:#84938c;font-size:12px;line-height:1.6}.field{margin:0 0 15px}.field label{display:block;margin:0 0 6px;color:#40534b;font-size:11px;font-weight:650}.field input{width:100%;height:42px;padding:0 11px;border:1px solid #dfe8e3;border-radius:7px;font:13px 'Segoe UI',sans-serif}.submit{width:100%;height:43px;border:0;border-radius:7px;background:#167e66;color:#fff;font-weight:700;cursor:pointer}.alert{margin-bottom:14px;padding:10px 12px;border-radius:7px;background:#fff4ef;color:#a84938;font-size:10px}.notice{margin-bottom:14px;padding:10px 12px;border-radius:7px;background:#eff7f3;color:#4f7565;font-size:10px;line-height:1.5}.switch{text-align:center;margin:18px 0 0;color:#87958f;font-size:11px}.switch a{color:#167b65;text-decoration:none;font-weight:650}
    </style>
</head>
<body><main class="card"><div class="brand"><b>t</b>TillSync<span style="color:#1ba385">.</span></div><div class="eyebrow">ACCOUNT RECOVERY</div><h1>Forgot your password?</h1><p class="sub">Enter your account email. If it belongs to a TillSync account, we’ll send a secure reset link.</p>
    @if ($errors->any())<div class="alert">{{ $errors->first() }}</div>@endif
    @if (session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    <form method="post" action="{{ route('password.email') }}">@csrf<div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus></div><button class="submit" type="submit">Send reset link</button></form>
    <p class="switch"><a href="{{ route('login') }}">Back to sign in</a></p>
</main></body>
</html>
