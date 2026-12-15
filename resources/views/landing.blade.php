<!doctype html>
<html lang="en">
<head>
    @php($canonicalUrl = rtrim((string) config('app.url'), '/') . '/')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <meta name="theme-color" content="#f6faf7">
    <meta name="robots" content="index,follow,max-image-preview:large">
    <meta name="description" content="TillSync helps Kenyan businesses reconcile M-Pesa, bank, cash, sales, and expenses in one clear workspace.">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <meta property="og:type" content="website">
    <meta property="og:locale" content="en_KE">
    <meta property="og:site_name" content="TillSync">
    <meta property="og:title" content="TillSync — M-Pesa and business reconciliation">
    <meta property="og:description" content="Reconcile M-Pesa, bank, cash, sales, and expenses in one clear workspace for Kenyan businesses.">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="TillSync — M-Pesa and business reconciliation">
    <meta name="twitter:description" content="Reconcile M-Pesa, bank, cash, sales, and expenses in one clear workspace for Kenyan businesses.">
    <title>TillSync | M-Pesa and Business Reconciliation in Kenya</title>
    @vite('resources/css/landing.css')
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@type": "SoftwareApplication",
        "name": "TillSync",
        "applicationCategory": "BusinessApplication",
        "operatingSystem": "Web",
        "description": "TillSync helps Kenyan businesses reconcile M-Pesa, bank, cash, sales, and expenses in one workspace.",
        "url": @json($canonicalUrl),
        "inLanguage": "en-KE",
        "publisher": {"@type": "Organization", "name": "TillSync"}
    }
    </script>
</head>
<body>
    <header class="site-header">
        <a class="brand" href="/" aria-label="TillSync home"><span class="brand-mark">t</span><span>TillSync<span class="brand-dot">.</span></span></a>
        <nav class="desktop-nav" aria-label="Main navigation"><a href="#product">Product</a><a href="#how-it-works">How it works</a><a href="#for-business">For your business</a></nav>
        <div class="header-actions"><a class="login-link" href="{{ route('login') }}">Sign in</a><a class="button button-small" href="{{ route('register') }}">Create account</a><details class="mobile-menu"><summary aria-label="Open navigation menu">Menu</summary><nav class="mobile-nav" aria-label="Mobile navigation"><a href="#product">Product</a><a href="#how-it-works">How it works</a><a href="#for-business">For your business</a></nav></details></div>
    </header>

    <main>
        <section class="hero">
            <div class="hero-copy">
                <div class="eyebrow">FINANCIAL CLARITY FOR KENYAN BUSINESSES</div>
                <h1>Know where every <span>shilling</span> went.</h1>
                <p class="hero-lead">Bring M-Pesa, bank, cash, and sales into one clear view. TillSync helps you spot what matches, what’s missing, and what needs a closer look.</p>
                <div class="hero-actions"><a class="button" href="{{ route('register') }}">Get started</a><a class="text-action" href="#how-it-works">See how it works</a></div>
                <div class="hero-proof"><span class="proof-icon">✓</span><span>Built for daily business finances</span><span>Business-local dates and currency</span></div>
            </div>

            <div class="hero-visual" aria-label="Illustration of a TillSync reconciliation dashboard">
                <div class="visual-orbit orbit-one"></div><div class="visual-orbit orbit-two"></div>
                <article class="preview-card">
                    <div class="floating-tag tag-mpesa"><span class="tag-mark">M</span><span><strong>M-Pesa received</strong><small>Confirmation recorded</small></span><b>Payment recorded</b></div>
                    <div class="preview-top"><div><span class="preview-eyebrow">SAMPLE VIEW: TODAY AT A GLANCE</span><strong>Daily overview</strong></div><span class="live-pill">Dashboard</span></div>
                    <div class="preview-total"><small>Payments received</small><strong>Live totals</strong><span class="up-tick">Across your channels</span></div>
                    <div class="preview-chart" aria-hidden="true"><div class="chart-labels"><span>8am</span><span>11am</span><span>2pm</span><span>5pm</span><span>8pm</span></div><svg viewBox="0 0 440 110" preserveAspectRatio="none"><defs><linearGradient id="chart-fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#24a47d" stop-opacity=".19"/><stop offset="1" stop-color="#24a47d" stop-opacity="0"/></linearGradient></defs><path d="M0 91 C28 89 36 71 62 77 S98 63 126 68 S160 46 190 56 S225 41 248 46 S282 25 310 38 S344 34 370 18 S412 28 440 7 V110 H0Z" fill="url(#chart-fill)"/><path d="M0 91 C28 89 36 71 62 77 S98 63 126 68 S160 46 190 56 S225 41 248 46 S282 25 310 38 S344 34 370 18 S412 28 440 7" fill="none" stroke="#18886d" stroke-width="3" stroke-linecap="round"/></svg></div>
                    <div class="preview-divider"></div>
                    <div class="preview-bottom"><span class="preview-check">✓</span><span><strong>Reconciliation is moving</strong><small>Payments are checked against recorded sales</small></span></div>
                </article>
                <div class="floating-tag tag-match"><span class="match-check">✓</span><span><strong>Sale matched</strong><small>Payment reconciled</small></span></div>
                <div class="visual-caption"><span></span> A clearer close starts with a clearer day.</div>
            </div>
        </section>

        <section class="trust-strip" aria-label="Supported financial workflows"><span>ONE WORKSPACE FOR</span><div><b class="trust-m">M</b> M-Pesa Till & Paybill</div><div><b class="trust-bank">▤</b> Bank transfers</div><div><b class="trust-cash">Cash</b> Cash & expenses</div><div>Recorded sales</div></section>

        <section id="product" class="section product-section">
            <div class="section-heading"><div class="eyebrow">A BETTER VIEW OF YOUR MONEY</div><h2>Less chasing numbers.<br><span>More confidence in your close.</span></h2><p>See payments beside the sales they belong to, and keep the exceptions easy to find.</p></div>
            <div class="feature-grid">
                <article class="feature-card feature-primary"><h3>Match payments to sales</h3><p>TillSync checks exact amounts and timing, then flags ambiguous or unmatched payments for review.</p><div class="feature-note">Matching status stays visible</div></article>
                <article class="feature-card"><h3>Keep every channel together</h3><p>Organize M-Pesa Till and Paybill, bank transfers, and cash in one business workspace.</p><div class="channel-pills"><span>M-Pesa</span><span>Bank</span><span>Cash</span></div></article>
                <article class="feature-card"><h3>Close with a clear record</h3><p>Review sales, receipts, unmatched items, and expenses before saving an auditable daily snapshot.</p><div class="feature-note">Daily, weekly, and monthly views</div></article>
            </div>
        </section>

        <section id="how-it-works" class="how-section">
            <div class="how-intro"><div class="eyebrow">HOW IT WORKS</div><h2>From scattered entries<br>to a clearer picture.</h2><p>Start with the records your business already keeps. TillSync brings them into a consistent workflow.</p><a class="text-action" href="{{ route('register') }}">Create your workspace</a></div>
            <div class="steps-list"><article><span class="step-number">01</span><div><h3>Connect your channels</h3><p>Set up Till, Paybill, bank, and cash channels. Daraja callback URLs are generated for secure C2B confirmations.</p></div></article><article><span class="step-number">02</span><div><h3>Record sales and expenses</h3><p>Capture business activity with amount, time, channel, and helpful references.</p></div></article><article><span class="step-number">03</span><div><h3>Review and reconcile</h3><p>See suggested matches, resolve exceptions, and keep a reasoned audit trail for corrections.</p></div></article></div>
        </section>

        <section id="for-business" class="closing-cta"><div class="cta-orb"></div><div class="eyebrow">MAKE THE NEXT CLOSE CLEARER</div><h2>Spend less time reconciling.<br><span>Know what needs your attention.</span></h2><p>Bring your daily financial records into one dependable workspace.</p><a class="button button-light" href="{{ route('register') }}">Create your TillSync account</a><small>Have an account? <a href="{{ route('login') }}">Sign in</a></small></section>
    </main>

    <footer class="site-footer"><small>© 2026 TillSync. Built for business in Kenya.</small><span class="footer-powered">Powered by <a href="https://karumegeek.guru/">karumegeek.guru</a></span></footer>
</body>
</html>
