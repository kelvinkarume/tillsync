<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Business reviews · TillSync Admin</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f5f8f6;color:#22382f;font:14px system-ui,sans-serif}.top{display:flex;justify-content:space-between;align-items:center;padding:18px max(24px,calc((100vw - 1100px)/2));background:#fff;border-bottom:1px solid #e7eee9}.brand{font-size:20px;font-weight:800;color:#18715b}.top form{margin:0}.logout{border:0;background:none;color:#547065;font-weight:650;cursor:pointer}.wrap{width:min(1100px,calc(100% - 36px));margin:40px auto}.eyebrow{color:#84978e;font-size:11px;font-weight:800;letter-spacing:1.4px}.heading{display:flex;justify-content:space-between;align-items:end;margin-bottom:22px}.heading h1{margin:6px 0;font-size:30px;letter-spacing:-.9px}.heading p{margin:0;color:#708279}.count{padding:8px 12px;border-radius:30px;background:#e7f4ed;color:#26724e;font-weight:750}.flash{margin-bottom:18px;padding:12px 15px;border-radius:9px;background:#e8f6ec;color:#277348}.list{display:grid;gap:14px}.card{padding:22px;background:#fff;border:1px solid #e4ece7;border-radius:14px}.card-head{display:flex;justify-content:space-between;gap:18px}.card h2{margin:0 0 6px;font-size:19px}.muted{color:#71837a;font-size:13px;line-height:1.6}.pending{white-space:nowrap;padding:5px 9px;height:max-content;border-radius:30px;background:#fff3d5;color:#8e6712;font-size:11px;font-weight:750}.meta{display:flex;flex-wrap:wrap;gap:8px 24px;margin:16px 0;color:#4e655a;font-size:13px}.meta span b{color:#809188;font-weight:600}.actions{display:grid;grid-template-columns:minmax(220px,1fr) auto auto;gap:9px;align-items:center;margin-top:15px}.actions textarea{min-height:42px;max-height:100px;resize:vertical;padding:10px;border:1px solid #dce7e0;border-radius:8px;font:inherit}.btn{padding:11px 14px;border:0;border-radius:8px;color:#fff;font-weight:750;cursor:pointer}.approve{background:#18785f}.reject{background:#ad4c3d}.empty{padding:55px 20px;text-align:center;background:#fff;border:1px solid #e4ece7;border-radius:14px;color:#71837a}.pagination{margin-top:20px}
        @media(max-width:650px){.top{padding:16px 18px}.wrap{margin:25px auto}.heading{align-items:start;gap:12px}.heading h1{font-size:25px}.count{font-size:11px}.card{padding:17px}.card-head{display:block}.pending{display:inline-block;margin:5px 0}.actions{grid-template-columns:1fr 1fr}.actions textarea{grid-column:1/-1}.btn{padding:12px 8px}}
    </style>
</head>
<body>
    <header class="top"><div class="brand">TillSync <span style="color:#1ba385">· Admin</span></div><form method="post" action="{{ route('logout') }}">@csrf<button class="logout" type="submit">Sign out</button></form></header>
    <main class="wrap">
        <div class="heading"><div><div class="eyebrow">PLATFORM ADMINISTRATION</div><h1>Business applications</h1><p>Review new businesses before enabling their TillSync workspace.</p></div><span class="count">{{ $businesses->total() }} awaiting review</span></div>
        @if (session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
        @if ($businesses->count())
            <div class="list">
                @foreach ($businesses as $business)
                    @php($owner = $business->users->first())
                    <article class="card">
                        <div class="card-head"><div><h2>{{ $business->name }}</h2><div class="muted">Registered {{ $business->created_at?->timezone($business->timezone)->format('d M Y, H:i') }} {{ $business->timezone }}</div></div><span class="pending">Pending</span></div>
                        <div class="meta"><span><b>Owner:</b> {{ $owner?->name ?? 'Unknown' }}</span><span><b>Email:</b> {{ $owner?->email ?? '—' }}</span><span><b>Email verified:</b> {{ $owner?->hasVerifiedEmail() ? 'Yes' : 'No' }}</span><span><b>Phone:</b> {{ $business->phone ?: '—' }}</span></div>
                        <form class="actions" method="post" action="{{ route('admin.business-reviews.update', $business) }}">@csrf<textarea name="review_note" maxlength="2000" placeholder="Required only if you decline the application"></textarea><button class="btn approve" name="decision" value="approved">Approve account</button><button class="btn reject" name="decision" value="rejected" onclick="return confirm('Decline this business application?')">Decline</button></form>
                    </article>
                @endforeach
            </div>
            <div class="pagination">{{ $businesses->links() }}</div>
        @else
            <div class="empty">No business applications are waiting for review.</div>
        @endif
    </main>
</body>
</html>
