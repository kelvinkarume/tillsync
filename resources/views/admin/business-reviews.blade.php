@extends('admin.layout')

@section('title', 'Business reviews')
@section('topbar-title', 'Business reviews')

@section('content')
    <section class="admin-heading">
        <div><div class="admin-eyebrow">PLATFORM ADMINISTRATION</div><h1>Business applications</h1><p>Pending businesses registered in the selected {{ request()->query('range', 'day') }}.</p></div>
        <span class="admin-status">{{ number_format($pendingCount) }} awaiting review</span>
    </section>

    @if($businesses->count())
        <div class="review-list">
            @foreach($businesses as $business)
                @php($owner = $business->users->first())
                <article class="review-card">
                    <div class="review-card-head"><div><h2>{{ $business->name }}</h2><div class="review-muted">Registered {{ $business->created_at?->timezone($business->timezone)->format('d M Y, H:i') }} {{ $business->timezone }}</div></div><span class="review-pending">Pending</span></div>
                    <div class="review-meta"><span><b>Owner:</b> {{ $owner?->name ?? 'Unknown' }}</span><span><b>Email:</b> {{ $owner?->email ?? '—' }}</span><span><b>Email verified:</b> {{ $owner?->hasVerifiedEmail() ? 'Yes' : 'No' }}</span><span><b>Phone:</b> {{ $business->phone ?: '—' }}</span></div>
                    <form class="review-actions" method="post" action="{{ route('admin.business-reviews.update', ['business' => $business, 'range' => request()->query('range', 'day')]) }}">@csrf<textarea name="review_note" maxlength="2000" placeholder="Required only if you decline the application" aria-label="Review note"></textarea><button class="review-action review-approve" name="decision" value="approved">Approve account</button><button class="review-action review-reject" name="decision" value="rejected" onclick="return confirm('Decline this business application?')">Decline</button></form>
                </article>
            @endforeach
        </div>
        <div class="admin-pagination">{{ $businesses->links() }}</div>
    @else
        <div class="review-empty">No business applications are waiting for review.</div>
    @endif
@endsection
