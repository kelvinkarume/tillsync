@extends('admin.layout')

@section('title', 'Platform overview')
@section('topbar-title', 'Overview')

@section('content')
    <section class="admin-heading">
        <div>
            <div class="admin-eyebrow">PLATFORM OVERVIEW</div>
            <h1>Admin dashboard</h1>
            <p>Live status across all TillSync businesses and payment activity.</p>
        </div>
        <a class="admin-button" href="{{ route('admin.business-reviews.index') }}">Review applications <span>{{ number_format($pendingCount) }}</span></a>
    </section>

    <section class="admin-metrics" aria-label="Platform statistics">
        <article class="admin-metric"><div class="admin-metric-label">Business workspaces</div><div class="admin-metric-value">{{ number_format($totalBusinesses) }}</div><div class="admin-metric-foot">All registered businesses</div></article>
        <article class="admin-metric"><div class="admin-metric-label">Awaiting review</div><div class="admin-metric-value admin-amber">{{ number_format($pendingCount) }}</div><div class="admin-metric-foot">Require an approval decision</div></article>
        <article class="admin-metric"><div class="admin-metric-label">Approved businesses</div><div class="admin-metric-value admin-accent">{{ number_format($approvedCount) }}</div><div class="admin-metric-foot">Business accounts enabled</div></article>
        <article class="admin-metric"><div class="admin-metric-label">Registered users</div><div class="admin-metric-value">{{ number_format($totalUsers) }}</div><div class="admin-metric-foot">Across all workspaces</div></article>
        <article class="admin-metric"><div class="admin-metric-label">Payments recorded</div><div class="admin-metric-value">{{ number_format($totalTransactions) }}</div><div class="admin-metric-foot">Excludes duplicate and voided records</div></article>
        <article class="admin-metric"><div class="admin-metric-label">Payments needing attention</div><div class="admin-metric-value {{ $attentionTransactions ? 'admin-amber' : 'admin-accent' }}">{{ number_format($attentionTransactions) }}</div><div class="admin-metric-foot">Unmatched or flagged for review</div></article>
    </section>

    <section class="admin-charts" aria-label="Business activity charts">
        <article class="admin-panel">
            <div class="admin-panel-heading"><div><h2>New business registrations</h2><p>Monthly totals for the latest six months</p></div></div>
            @if($totalBusinesses)
                <div class="admin-bars" role="img" aria-label="Bar chart showing new business registrations by month">
                    @foreach($registrations as $month)
                        <div class="admin-bar-row"><span>{{ $month['label'] }}</span><div class="admin-bar-track"><i style="width: {{ $month['count'] ? max(2, round($month['count'] / $maxRegistrations * 100)) : 0 }}%"></i></div><strong>{{ $month['count'] }}</strong></div>
                    @endforeach
                </div>
            @else
                <div class="admin-chart-empty">Registration data will appear here as businesses join.</div>
            @endif
        </article>
        <article class="admin-panel">
            <div class="admin-panel-heading"><div><h2>Business approval status</h2><p>Current state of all business workspaces</p></div></div>
            <div class="admin-approval-chart">
                <div class="admin-donut" style="{{ $approvalChartStyle }}" role="img" aria-label="Pie chart showing business approval status"><div class="admin-donut-hole"><strong>{{ number_format($totalBusinesses) }}</strong><span>businesses</span></div></div>
                <div class="admin-legend">
                    <div class="admin-legend-row"><i style="background:#168b70"></i><span>Approved</span><strong>{{ number_format($approvedCount) }}</strong></div>
                    <div class="admin-legend-row"><i style="background:#e8b66e"></i><span>Pending</span><strong>{{ number_format($pendingCount) }}</strong></div>
                    <div class="admin-legend-row"><i style="background:#d98a78"></i><span>Declined</span><strong>{{ number_format($rejectedCount) }}</strong></div>
                </div>
            </div>
        </article>
    </section>

    <section class="admin-panel admin-pending">
        <div class="admin-panel-heading"><div><h2>Applications to review</h2><p>The latest pending business accounts</p></div><a class="admin-button" href="{{ route('admin.business-reviews.index') }}">Open review queue</a></div>
        @if($pendingBusinesses->isNotEmpty())
            <div class="admin-pending-list">
                @foreach($pendingBusinesses as $business)
                    @php($owner = $business->users->first())
                    <div class="admin-pending-row"><div><strong>{{ $business->name }}</strong><small>{{ $owner?->name ?? 'Owner pending' }}{{ $owner?->email ? ' · '.$owner->email : '' }}</small></div><span class="admin-status">Pending review</span></div>
                @endforeach
            </div>
        @else
            <div class="admin-empty">No applications are waiting for review.</div>
        @endif
    </section>
@endsection
