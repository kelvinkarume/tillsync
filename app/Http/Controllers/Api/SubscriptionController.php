<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        ]]);
    }
}
