<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <meta name="theme-color" content="#f6f9f7">
    <title>Join {{ $invitation->business->name }} · TillSync</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:24px;display:grid;place-items:center;background:#f6f9f7;color:#22352e;font:14px 'Segoe UI',sans-serif}.card{width:min(100%,480px);padding:34px;background:#fff;border:1px solid #e7eeea;border-radius:14px;box-shadow:0 14px 40px #15372b0b}.brand{display:flex;align-items:center;gap:8px;margin-bottom:25px;color:#176d59;font-size:19px;font-weight:750}.brand b{display:grid;place-items:center;width:30px;height:30px;border-radius:8px;background:#16846b;color:white}.eyebrow{color:#92a29a;font-size:9px;font-weight:700;letter-spacing:1.2px}.card h1{margin:8px 0;font-size:24px;letter-spacing:-.7px}.sub{color:#84938c;font-size:12px;line-height:1.7}.role{display:inline-block;margin:7px 0 18px;padding:7px 10px;border-radius:16px;background:#eff7f3;color:#167e66;font-size:10px;font-weight:700;text-transform:capitalize}.field{margin:0 0 14px}.field label{display:block;margin:0 0 6px;color:#40534b;font-size:11px;font-weight:650}.field input{width:100%;height:41px;padding:0 10px;border:1px solid #dfe8e3;border-radius:6px;font:13px 'Segoe UI',sans-serif}.terms{display:flex;gap:7px;align-items:flex-start;margin:12px 0 18px;color:#75857d;font-size:10px;line-height:1.5}.submit{width:100%;height:42px;border:0;border-radius:6px;background:#167e66;color:#fff;font-weight:700;cursor:pointer}.switch{text-align:center;margin:16px 0 0;color:#829088;font-size:11px}.switch a{color:#167b65;font-weight:650}.alert{margin:12px 0;padding:10px;border-radius:6px;background:#fff2ee;color:#a34337;font-size:10px}.notice{margin:12px 0;padding:11px;border-radius:6px;background:#eff7f3;color:#4e7162;font-size:10px;line-height:1.6}
    </style>
</head>
<body><main class="card"><div class="brand"><b>t</b>TillSync<span style="color:#1ba385">.</span></div><div class="eyebrow">BUSINESS INVITATION</div><h1>Join {{ $invitation->business->name }}</h1><p class="sub">{{ $invitation->invitedBy?->name ?? 'A business owner' }} invited <strong>{{ $invitation->email }}</strong> to work with this business.</p><span class="role">{{ $invitation->role }}</span>
    @if ($errors->any())<div class="alert">{{ $errors->first() }}</div>@endif
    @if ($signedInUser && strtolower($signedInUser->email) !== strtolower($invitation->email))
        <div class="notice">You are signed in as {{ $signedInUser->email }}. Sign out, then open this invitation again using {{ $invitation->email }}.</div><form method="post" action="{{ route('logout') }}">@csrf<button class="submit" type="submit">Sign out</button></form>
    @elseif ($existingAccount && ! $signedInUser)
        <div class="notice">This email already has a TillSync account. Sign in with {{ $invitation->email }} to accept this invitation.</div><a class="submit" style="display:grid;place-items:center;text-decoration:none" href="{{ route('login', ['invitation' => $token]) }}">Sign in to continue</a>
    @else
        <form method="post" action="{{ route('invitations.accept', ['token' => $token]) }}">@csrf
            @if (! $signedInUser)
                <div class="field"><label for="name">Your name</label><input id="name" name="name" value="{{ old('name') }}" maxlength="120" autocomplete="name" required></div>
                <div class="field"><label for="password">Create a password</label><input id="password" type="password" name="password" minlength="10" autocomplete="new-password" required></div>
                <div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" type="password" name="password_confirmation" minlength="10" autocomplete="new-password" required></div>
                <label class="terms"><input type="checkbox" name="terms" value="1" required> I agree to the TillSync terms of service.</label>
            @endif
            <button class="submit" type="submit">Accept invitation</button>
        </form>
    @endif
    <p class="switch">Invitation expires {{ $invitation->expires_at->timezone($invitation->business->timezone)->format('j M Y, g:i a') }}.</p>
</main></body></html>
