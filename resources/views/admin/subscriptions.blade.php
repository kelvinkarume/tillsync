@extends('admin.layout')

@section('title', 'Subscriptions')
@section('topbar-title', 'Subscriptions')

@section('content')
    <section class="admin-heading">
        <div><div class="admin-eyebrow">PLATFORM BILLING</div><h1>Client subscriptions</h1><p>Payment activity for the selected {{ request()->query('range', 'day') }}. Price changes apply to new requests.</p></div>
    </section>

    <section class="admin-metrics subscription-admin-metrics" aria-label="Subscription payment totals">
        <article class="admin-metric"><div class="admin-metric-label">Monthly price</div><div class="admin-metric-value">KSh {{ number_format((int) ($plan?->amount_minor ?? 0) / 100) }}</div><div class="admin-metric-foot">Applies to new payment requests</div></article>
        <article class="admin-metric"><div class="admin-metric-label">Confirmed payments</div><div class="admin-metric-value admin-accent">{{ number_format($paidCount) }}</div><div class="admin-metric-foot">M-Pesa payments confirmed</div></article>
        <article class="admin-metric"><div class="admin-metric-label">Confirmed total</div><div class="admin-metric-value">KSh {{ number_format($paidTotalMinor / 100) }}</div><div class="admin-metric-foot">Across all client workspaces</div></article>
    </section>

    <section class="admin-panel subscription-price-panel">
        <div class="admin-panel-heading"><div><h2>Set monthly amount</h2><p>Changes affect future requests. Existing requests keep their original amount.</p></div></div>
        <form class="subscription-price-form" method="post" action="{{ route('admin.subscriptions.price', ['range' => request()->query('range', 'day')]) }}">
            @csrf
            <label for="amount_kes">Monthly subscription (KSh)</label>
            <input id="amount_kes" name="amount_kes" type="number" min="1" max="500000" step="1" value="{{ old('amount_kes', (int) (($plan?->amount_minor ?? 0) / 100)) }}" required>
            <button class="admin-button" type="submit">Save monthly price</button>
        </form>
        @error('amount_kes')<p class="admin-form-error" role="alert">{{ $message }}</p>@enderror
    </section>

    <section class="admin-panel subscription-payments-panel">
        <div class="admin-panel-heading"><div><h2>Subscription payment history</h2><p>Payment requests and confirmation status from M-Pesa STK Push.</p></div></div>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th>WORKSPACE</th><th>AMOUNT</th><th>PHONE</th><th>STATUS</th><th>M-PESA RECEIPT</th><th>REQUESTED</th></tr></thead>
                <tbody>
                    @forelse($payments as $payment)
                        <tr><td>{{ $payment->business?->name ?? 'Workspace removed' }}</td><td>KSh {{ number_format($payment->amount_minor / 100) }}</td><td>{{ $payment->phone_number }}</td><td><span class="subscription-payment-status {{ $payment->status }}">{{ ucfirst($payment->status) }}</span>@if($payment->status === 'failed' && $payment->result_description)<small class="subscription-payment-note">{{ $payment->result_description }}</small>@endif</td><td>{{ $payment->mpesa_receipt ?? '—' }}</td><td>{{ $payment->created_at?->format('d M Y, H:i') }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="subscription-admin-empty">No client payment requests yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $payments->links() }}</div>
    </section>
@endsection
