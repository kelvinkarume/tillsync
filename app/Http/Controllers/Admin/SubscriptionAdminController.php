<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class SubscriptionAdminController extends Controller
{
    public function index(Request $request): View
    {
        $plan = SubscriptionPlan::query()->where('key', 'monthly')->first();
        [$start, $end] = DateRange::forTimezone($request, (string) config('app.timezone'));
        $paymentQuery = SubscriptionPayment::query()->whereBetween('created_at', [$start, $end]);
        $payments = (clone $paymentQuery)->with('business:id,name')->latest()->paginate(30);
        $paidPayments = (clone $paymentQuery)->where('status', 'paid');

        return view('admin.subscriptions', [
            'plan' => $plan,
            'payments' => $payments,
            'paidCount' => (clone $paidPayments)->count(),
            'paidTotalMinor' => (int) (clone $paidPayments)->sum('amount_minor'),
            'pendingCount' => Business::query()->where('approval_status', 'pending')->count(),
            'selectedRange' => $request->query('range', 'day'),
        ]);
    }

    public function updatePrice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'amount_kes' => ['required', 'integer', 'min:1', 'max:500000'],
        ]);

        $plan = SubscriptionPlan::query()->firstOrNew(['key' => 'monthly']);
        $previousAmount = (int) ($plan->amount_minor ?? 0);
        $plan->fill([
            'name' => 'Monthly subscription',
            'trial_days' => 0,
            'amount_minor' => (int) $validated['amount_kes'] * 100,
            'currency_code' => 'KES',
            'is_active' => true,
        ])->save();

        Log::info('TillSync monthly subscription price updated.', [
            'admin_id' => $request->user()->id,
            'previous_amount_minor' => $previousAmount,
            'amount_minor' => $plan->amount_minor,
        ]);

        return back()->with('status', 'Monthly subscription price updated. New price applies to future payment requests.');
    }
}
