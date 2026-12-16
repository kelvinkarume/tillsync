<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPayment;
use App\Services\DarajaStkPush;
use App\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Throwable;

class SubscriptionController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $trialPlan = SubscriptionPlan::query()->where('key', 'trial')->where('is_active', true)->firstOrFail();
        $subscription = $business->subscription()->firstOrCreate([], [
            'plan_key' => $trialPlan->key,
            'status' => 'trial',
            'started_at' => CarbonImmutable::now($business->timezone),
            'trial_ends_at' => CarbonImmutable::now($business->timezone)->addDays($trialPlan->trial_days),
        ]);
        $plan = $subscription->plan()->first();
        $monthlyPlan = SubscriptionPlan::query()->where('key', 'monthly')->where('is_active', true)->first();
        [$rangeStart, $rangeEnd] = DateRange::forBusiness($request, $business);
        $payments = $business->subscriptionPayments()->whereBetween('created_at', [$rangeStart, $rangeEnd])->latest()->limit(30)->get();

        return response()->json(['data' => [
            'plan' => ['key' => $subscription->plan_key, 'name' => $plan?->name ?? ucfirst(str_replace('_', ' ', $subscription->plan_key))],
            'status' => $subscription->effectiveStatus(),
            'started_at' => $subscription->started_at?->timezone($business->timezone)->toIso8601String(),
            'trial_ends_at' => $subscription->trial_ends_at?->timezone($business->timezone)->toIso8601String(),
            'days_remaining' => $subscription->trial_ends_at
                ? max(0, (int) CarbonImmutable::now($business->timezone)->startOfDay()->diffInDays($subscription->trial_ends_at->startOfDay(), false))
                : null,
            'currency' => $business->currency,
            'billing_provider' => $subscription->billing_provider,
            'current_period_ends_at' => $subscription->current_period_ends_at?->timezone($business->timezone)->toIso8601String(),
            'cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
            'paid_plans_configured' => SubscriptionPlan::query()->where('is_active', true)->where('amount_minor', '>', 0)->exists(),
            'monthly_amount_kes' => $monthlyPlan ? intdiv((int) $monthlyPlan->amount_minor, 100) : null,
            'monthly_plan_active' => (bool) $monthlyPlan?->amount_minor,
            'payments' => $payments->map(fn (SubscriptionPayment $payment) => [
                'id' => $payment->id,
                'amount_kes' => intdiv((int) $payment->amount_minor, 100),
                'currency' => $payment->currency_code,
                'phone_number' => $payment->phone_number,
                'status' => $payment->status,
                'mpesa_receipt' => $payment->mpesa_receipt,
                'result_description' => $payment->result_description,
                'created_at' => $payment->created_at?->toIso8601String(),
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ]),
        ]]);
    }

    public function pay(Request $request, DarajaStkPush $stkPush): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate(['phone_number' => ['required', 'string', 'max:24']]);
        $phone = preg_replace('/[\s()\-]/', '', $validated['phone_number']);
        if (str_starts_with($phone, '+')) {
            $phone = substr($phone, 1);
        }
        if (preg_match('/^0[17]\d{8}$/', $phone)) {
            $phone = '254'.substr($phone, 1);
        } elseif (preg_match('/^[17]\d{8}$/', $phone)) {
            $phone = '254'.$phone;
        }
        if (! preg_match('/^254[17]\d{8}$/', $phone)) {
            throw ValidationException::withMessages(['phone_number' => 'Enter a valid Kenyan M-Pesa number, such as 0712345678.']);
        }

        $plan = SubscriptionPlan::query()->where('key', 'monthly')->where('is_active', true)->first();
        if (! $plan || (int) $plan->amount_minor < 100) {
            return response()->json(['message' => 'Monthly subscription payments are not available yet. Contact TillSync support.'], 409);
        }

        $payment = DB::transaction(function () use ($business, $plan, $phone): SubscriptionPayment {
            $lockedBusiness = Business::query()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            $lockedBusiness->subscriptionPayments()->where('status', 'pending')
                ->where('created_at', '<', now()->subMinutes(5))
                ->update(['status' => 'failed', 'result_description' => 'Payment request expired. Please try again.', 'updated_at' => now()]);

            if ($lockedBusiness->subscriptionPayments()->where('status', 'pending')->exists()) {
                abort(409, 'An M-Pesa payment request is already waiting for confirmation. Check your phone or refresh payment status.');
            }

            return $lockedBusiness->subscriptionPayments()->create([
                'plan_key' => $plan->key,
                'amount_minor' => (int) $plan->amount_minor,
                'currency_code' => 'KES',
                'phone_number' => $phone,
                'status' => 'pending',
            ]);
        });

        try {
            $requestIds = $stkPush->initiate($payment);
            $payment->forceFill($requestIds)->save();
        } catch (Throwable $exception) {
            report($exception);
            Log::warning('Subscription M-Pesa STK request failed.', [
                'subscription_payment_id' => $payment->id,
                'environment' => config('daraja.environment'),
            ]);
            $payment->forceFill([
                'status' => 'failed',
                'result_description' => 'We could not start an M-Pesa payment. Check the setup and try again.',
            ])->save();

            return response()->json(['message' => 'We could not start an M-Pesa payment. Please try again later.'], 503);
        }

        return response()->json([
            'data' => [
                'id' => $payment->id,
                'status' => $payment->status,
                'amount_kes' => intdiv((int) $payment->amount_minor, 100),
                'phone_number' => $payment->phone_number,
            ],
            'message' => 'Check your phone and enter your M-Pesa PIN to approve the payment.',
        ], 202);
    }
}
