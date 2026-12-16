<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\ReconciliationService;
use App\Services\BusinessAttentionNotifier;
use App\Support\DateRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FinancialTransactionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $business = $request->attributes->get('currentBusiness');
        [$start, $end] = DateRange::forBusiness($request, $business);

        return response()->json($business->financialTransactions()
            ->with(['paymentChannel:id,name,type', 'sale:id,reference', 'correction'])
            ->whereBetween('occurred_at', [$start, $end])
            ->latest('occurred_at')->paginate(25));
    }

    public function store(Request $request, ReconciliationService $reconciliation, BusinessAttentionNotifier $notifier): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_if($idempotencyKey !== null && (strlen($idempotencyKey) > 120 || trim($idempotencyKey) === ''), 422, 'Idempotency-Key must be 1 to 120 characters.');

        $transactionCodeRules = ['nullable', 'string', 'max:64'];
        if ($idempotencyKey === null) {
            $transactionCodeRules[] = Rule::unique('financial_transactions', 'transaction_code')
                ->where(fn (Builder $query) => $query->where('business_id', $business->id));
        }

        $validated = $request->validate([
            'payment_channel_id' => [
                'nullable',
                Rule::exists('payment_channels', 'id')->where(fn (Builder $query) => $query
                    ->where('business_id', $business->id)->where('is_active', true)),
            ],
            'transaction_code' => $transactionCodeRules,
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'payer_name' => ['nullable', 'string', 'max:160'],
            'payer_phone' => ['nullable', 'string', 'max:20'],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
        ]);

        $requestHash = hash('sha256', json_encode($validated, JSON_THROW_ON_ERROR));

        $outcome = DB::transaction(function () use ($business, $validated, $idempotencyKey, $requestHash) {
            $lockedBusiness = Business::query()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            if (! empty($validated['payment_channel_id'])) {
                $channel = $lockedBusiness->paymentChannels()->whereKey($validated['payment_channel_id'])->lockForUpdate()->firstOrFail();
                abort_unless($channel->is_active, 409, 'This payment channel was disabled. Choose an active channel and try again.');
            }

            if ($idempotencyKey !== null) {
                $existing = $lockedBusiness->financialTransactions()
                    ->where('source', 'api')
                    ->where('external_id', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    abort_unless(hash_equals((string) $existing->idempotency_hash, $requestHash), 409, 'This Idempotency-Key was already used for a different transaction.');

                    return ['transaction' => $existing, 'created' => false];
                }
            }

            if (! empty($validated['transaction_code']) && $lockedBusiness->financialTransactions()
                ->where('transaction_code', $validated['transaction_code'])->exists()) {
                abort(409, 'A transaction with this code already exists for the business.');
            }

            $transaction = $lockedBusiness->financialTransactions()->create([
                ...$validated,
                'source' => 'api',
                'external_id' => $idempotencyKey,
                'idempotency_hash' => $idempotencyKey === null ? null : $requestHash,
                'currency' => $lockedBusiness->currency,
                'status' => 'unmatched',
            ]);

            return ['transaction' => $transaction, 'created' => true];
        });

        if ($outcome['created']) {
            $reconciliation->reconcile($business);
            $outcome['transaction']->refresh();
            if ($outcome['transaction']->status === 'unmatched') {
                $notifier->unmatchedPayment($business, $outcome['transaction']);
            }
        }

        return response()->json(['data' => $outcome['transaction']], $outcome['created'] ? 201 : 200);
    }
}
