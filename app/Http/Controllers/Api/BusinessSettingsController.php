<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BusinessSettingsController extends Controller
{
    private const CURRENCIES = ['KES', 'USD', 'EUR', 'GBP', 'TZS', 'UGX', 'RWF', 'ZAR'];

    public function show(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');

        return response()->json(['data' => $business->only(['id', 'name', 'phone', 'email', 'currency', 'timezone'])]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'currency' => ['required', 'string', Rule::in(self::CURRENCIES)],
            'timezone' => ['required', Rule::in(['Africa/Nairobi'])],
        ]);

        DB::transaction(function () use ($business, $request, $validated): void {
            $locked = Business::query()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            $before = $locked->only(['phone', 'email', 'currency', 'timezone']);
            if ($before['currency'] !== $validated['currency']) {
                $hasFinancialHistory = $locked->sales()->exists()
                    || $locked->financialTransactions()->exists()
                    || $locked->expenses()->exists()
                    || $locked->dailyClosings()->exists();
                $hasMpesaChannel = $locked->paymentChannels()->whereIn('type', ['mpesa_till', 'mpesa_paybill'])->exists();

                abort_if($hasFinancialHistory || $hasMpesaChannel, 409, 'Currency cannot be changed after financial activity or an M-Pesa channel has been configured.');
            }
            $locked->update($validated);
            $after = $locked->only(['phone', 'email', 'currency', 'timezone']);

            if ($before !== $after) {
                AuditLog::create([
                    'business_id' => $locked->id,
                    'actor_id' => $request->user()->id,
                    'event' => 'business.settings_updated',
                    'subject_type' => Business::class,
                    'subject_id' => $locked->id,
                    'before_state' => $before,
                    'after_state' => $after,
                    'reason' => 'Business contact and regional settings updated.',
                ]);
            }
        });

        return response()->json(['data' => $business->fresh()->only(['id', 'name', 'phone', 'email', 'currency', 'timezone'])]);
    }
}
