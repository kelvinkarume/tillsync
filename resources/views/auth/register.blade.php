<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>Create your TillSync account</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f6f9f7;color:#22352e;font:14px 'Segoe UI',sans-serif;min-height:100vh;display:grid;place-items:center;padding:24px}.card{width:min(100%,440px);background:#fff;border:1px solid #e7eeea;border-radius:14px;padding:34px 38px;box-shadow:0 14px 40px #15372b0b}.brand{font-size:21px;font-weight:750;color:#176d59;letter-spacing:-.6px;margin-bottom:27px}.brand b{display:inline-grid;place-items:center;background:#16846b;color:white;border-radius:9px;width:30px;height:30px;margin-right:7px}.eyebrow{font-size:10px;font-weight:700;letter-spacing:1.2px;color:#92a29a}.card h1{font-size:25px;letter-spacing:-.7px;margin:9px 0 6px}.sub{color:#84938c;font-size:12px;margin:0 0 22px}.field{margin:0 0 14px}.field label{display:block;font-weight:650;font-size:11px;margin:0 0 6px;color:#40534b}.field input{height:41px;border:1px solid #dfe8e3;border-radius:7px;padding:0 11px;width:100%;font:13px inherit;outline:none}.field input:focus{border-color:#16846b;box-shadow:0 0 0 3px #16846b16}.row{display:grid;grid-template-columns:1fr 1fr;gap:12px}.terms{display:flex;align-items:flex-start;gap:8px;color:#788980;font-size:10px;line-height:1.5;margin:17px 0}.terms input{margin:1px 0 0;accent-color:#16846b}.terms a,.switch a{color:#167b65;text-decoration:none;font-weight:650}.submit{width:100%;height:43px;border:0;border-radius:7px;background:#167e66;color:#fff;font-weight:700;cursor:pointer}.submit:hover{background:#116d59}.switch{text-align:center;font-size:11px;color:#87958f;margin:18px 0 0}.error{color:#b7483f;font-size:10px;margin-top:5px}.alert{padding:10px 12px;background:#fff4ef;color:#a84938;border-radius:7px;font-size:11px;margin-bottom:15px}@media(max-width:480px){.card{padding:27px 22px}.row{grid-template-columns:1fr;gap:0}}
    </style>
</head>
<body>
    <main class="card">
        <div class="brand"><b>t</b>TillSync<span style="color:#1ba385">.</span></div>
        <div class="eyebrow">GET STARTED</div>
        <h1>Create your account</h1>
        <p class="sub">Set up your business workspace in a few steps.</p>
        @if ($errors->any())<div class="alert">Please check the details below and try again.</div>@endif
        <form method="post" action="{{ route('register.store') }}">
            @csrf
            <div aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden"><label for="website">Leave this field empty</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
            <div class="field"><label for="name">Your name</label><input id="name" name="name" value="{{ old('name') }}" autocomplete="name" required>@error('name')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="business_name">Business name</label><input id="business_name" name="business_name" value="{{ old('business_name') }}" autocomplete="organization" required>@error('business_name')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="row"><div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>@error('email')<div class="error">{{ $message }}</div>@enderror</div><div class="field"><label for="phone">Phone number <span style="font-weight:400;color:#9aa7a0">(optional)</span></label><input id="phone" name="phone" value="{{ old('phone') }}" autocomplete="tel">@error('phone')<div class="error">{{ $message }}</div>@enderror</div></div>
            <div class="row"><div class="field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="new-password" required>@error('password')<div class="error">{{ $message }}</div>@enderror</div><div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required></div></div>
            <label class="terms"><input type="checkbox" name="terms" value="1" required {{ old('terms') ? 'checked' : '' }}><span>I agree to the TillSync terms of service and privacy policy.</span></label>@error('terms')<div class="error">{{ $message }}</div>@enderror
            <button class="submit" type="submit">Create business account</button>
        </form>
        <p class="switch">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
    </main>
</body>
</html>
