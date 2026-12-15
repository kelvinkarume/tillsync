<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>Sign in to TillSync</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f6f9f7;color:#22352e;font:14px 'Segoe UI',sans-serif;min-height:100vh;display:grid;place-items:center;padding:24px}.card{width:min(100%,410px);background:#fff;border:1px solid #e7eeea;border-radius:14px;padding:36px 38px;box-shadow:0 14px 40px #15372b0b}.brand{font-size:21px;font-weight:750;color:#176d59;letter-spacing:-.6px;margin-bottom:27px}.brand b{display:inline-grid;place-items:center;background:#16846b;color:white;border-radius:9px;width:30px;height:30px;margin-right:7px}.eyebrow{font-size:10px;font-weight:700;letter-spacing:1.2px;color:#92a29a}.card h1{font-size:25px;letter-spacing:-.7px;margin:9px 0 6px}.sub{color:#84938c;font-size:12px;margin:0 0 23px}.field{margin:0 0 15px}.field label{display:block;font-weight:650;font-size:11px;margin:0 0 6px;color:#40534b}.field input{height:42px;border:1px solid #dfe8e3;border-radius:7px;padding:0 11px;width:100%;font:13px 'Segoe UI',sans-serif;outline:none}.field input:focus{border-color:#16846b;box-shadow:0 0 0 3px #16846b16}.remember{display:flex;align-items:center;gap:7px;color:#788980;font-size:11px;margin:7px 0 18px}.remember input{accent-color:#16846b}.submit{width:100%;height:43px;border:0;border-radius:7px;background:#167e66;color:#fff;font-weight:700;cursor:pointer}.alert{padding:10px 12px;background:#fff4ef;color:#a84938;border-radius:7px;font-size:11px;margin-bottom:15px}.switch{text-align:center;font-size:11px;color:#87958f;margin:18px 0 0}.switch a{color:#167b65;text-decoration:none;font-weight:650}
    </style>
</head>
<body>
    <main class="card">
        <div class="brand"><b>t</b>TillSync<span style="color:#1ba385">.</span></div>
        @if (session('status'))<div style="margin-bottom:14px;padding:10px 12px;border-radius:7px;background:#eff7f3;color:#4f7565;font-size:10px;line-height:1.5" role="status">{{ session('status') }}</div>@endif
        <div class="eyebrow">WELCOME BACK</div>
        <h1>Sign in to TillSync</h1>
        <p class="sub">Your business finances, all in one place.</p>
        @if ($errors->any())<div class="alert">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('login.store') }}">
            @csrf
            @if (request('invitation'))<input type="hidden" name="invitation" value="{{ request('invitation') }}">@endif
            <div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus></div>
            <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
            <label class="remember"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
            <p style="text-align:right;margin:-10px 0 17px;font-size:10px"><a style="color:#167b65;text-decoration:none;font-weight:650" href="{{ route('password.request') }}">Forgot password?</a></p>
            <button class="submit" type="submit">Sign in</button>
        </form>
        <p class="switch">New to TillSync? <a href="{{ route('register') }}">Create an account</a></p>
    </main>
</body>
</html>
