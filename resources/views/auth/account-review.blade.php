<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Business account review · TillSync</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:24px;display:grid;place-items:center;background:#f5f8f6;color:#20382f;font:15px system-ui,sans-serif}.card{width:min(100%,520px);padding:38px;background:#fff;border:1px solid #e4ece7;border-radius:18px;box-shadow:0 20px 60px #183c2c0c}.brand{color:#16745e;font-weight:800;font-size:22px}.eyebrow{margin-top:36px;color:#6d897c;font-size:11px;font-weight:800;letter-spacing:1.4px}.card h1{margin:10px 0;font-size:30px;letter-spacing:-1px}.copy{color:#6a7d74;line-height:1.65}.business{margin:22px 0;padding:16px;border:1px solid #e6ede9;border-radius:12px}.business strong{display:block;font-size:16px}.status{display:inline-block;margin-top:8px;padding:5px 9px;border-radius:99px;background:#fff4d8;color:#89620c;font-size:11px;font-weight:750}.status.approved{background:#e5f6ed;color:#20704c}.status.rejected{background:#fff0ed;color:#a54131}.note{margin:12px 0 0;color:#825b4b;font-size:13px;line-height:1.55}.actions{display:flex;gap:12px;align-items:center;margin-top:25px}.button{display:inline-block;padding:12px 16px;border:0;border-radius:9px;background:#18765f;color:#fff;text-decoration:none;font-weight:700;cursor:pointer}.text-button{padding:10px 0;border:0;background:none;color:#537266;font-weight:650;cursor:pointer}
    </style>
</head>
<body>
    <main class="card">
        <div class="brand">TillSync<span style="color:#1ba385">.</span></div>
        <div class="eyebrow">BUSINESS ONBOARDING</div>
        @if ($businesses->contains('approval_status', 'pending'))
            <h1>Your account is under review</h1>
            <p class="copy">We’re reviewing your business details. You can use the dashboard after approval. We’ll keep this page as your status center.</p>
        @elseif ($businesses->contains('approval_status', 'rejected'))
            <h1>We need to review your application</h1>
            <p class="copy">Your business application was not approved. Read the note below and contact TillSync support if you need help.</p>
        @else
            <h1>Your business is approved</h1>
            <p class="copy">Your workspace is ready. Verify your email if needed, then open your dashboard to add your M-Pesa Till or Paybill.</p>
        @endif

        @forelse ($businesses as $business)
            <section class="business">
                <strong>{{ $business->name }}</strong>
                <span class="status {{ $business->approval_status }}">{{ ucfirst($business->approval_status) }}</span>
                @if ($business->review_note && $business->approval_status === 'rejected')<p class="note">{{ $business->review_note }}</p>@endif
            </section>
        @empty
            <p class="copy">This login is not connected to a business yet. Accept a team invitation or contact your business owner.</p>
        @endforelse

        <div class="actions">
            @if ($businesses->contains('approval_status', 'approved'))
                @if (auth()->user()->hasVerifiedEmail())<a class="button" href="{{ route('dashboard') }}">Open dashboard</a>@else<a class="button" href="{{ route('verification.notice') }}">Verify your email</a>@endif
            @endif
            <form method="post" action="{{ route('logout') }}">@csrf<button class="text-button" type="submit">Sign out</button></form>
        </div>
    </main>
</body>
</html>
