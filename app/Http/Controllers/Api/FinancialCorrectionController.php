<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Expense;
use App\Models\FinancialCorrection;
use App\Models\FinancialTransaction;
use App\Models\Sale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinancialCorrectionController extends Controller
{
    public function sale(Request $request, string $business, string $sale): JsonResponse
    {
        $currentBusiness = $request->attributes->get('currentBusiness');
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']])['reason'];

        $correction = DB::transaction(function () use ($request, $currentBusiness, $sale, $reason) {
            $record = $currentBusiness->sales()->whereKey($sale)->lockForUpdate()->firstOrFail();
            abort_if($record->correction()->exists(), 409, 'This sale has already been voided.');
            $hasLiveMatch = $record->financialTransactions()->where('status', 'matched')->whereDoesntHave('correction')->exists();
            abort_if($hasLiveMatch, 409, 'Void the matched payment before voiding this sale.');

            return $this->record($request, $currentBusiness, $record, [
                'reference' => $record->reference, 'amount' => $record->amount,
                'currency' => $record->currency, 'sold_at' => $record->sold_at->toIso8601String(),
            ], $reason);
        });

        return response()->json(['data' => $correction], 201);
    }

    public function transaction(Request $request, string $business, string $transaction): JsonResponse
    {
        $currentBusiness = $request->attributes->get('currentBusiness');
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']])['reason'];

        $correction = DB::transaction(function () use ($request, $currentBusiness, $transaction, $reason) {
            $record = $currentBusiness->financialTransactions()->whereKey($transaction)->lockForUpdate()->firstOrFail();
            abort_if($record->correction()->exists(), 409, 'This payment has already been voided.');

            return $this->record($request, $currentBusiness, $record, [
                'transaction_code' => $record->transaction_code, 'amount' => $record->amount,
                'currency' => $record->currency, 'status' => $record->status,
                'sale_id' => $record->sale_id, 'occurred_at' => $record->occurred_at->toIso8601String(),
            ], $reason);
        });

        return response()->json(['data' => $correction], 201);
    }

    public function expense(Request $request, string $business, string $expense): JsonResponse
    {
        $currentBusiness = $request->attributes->get('currentBusiness');
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']])['reason'];

        $correction = DB::transaction(function () use ($request, $currentBusiness, $expense, $reason) {
            $record = $currentBusiness->expenses()->whereKey($expense)->lockForUpdate()->firstOrFail();
            abort_if($record->correction()->exists(), 409, 'This expense has already been voided.');

            return $this->record($request, $currentBusiness, $record, [
                'category' => $record->category, 'description' => $record->description,
                'amount' => $record->amount, 'currency' => $record->currency,
                'incurred_at' => $record->incurred_at->toIso8601String(),
            ], $reason);
        });

        return response()->json(['data' => $correction], 201);
    }

    private function record(Request $request, Business $business, Sale|FinancialTransaction|Expense $record, array $originalState, string $reason): FinancialCorrection
    {
        $correction = FinancialCorrection::create([
            'business_id' => $business->id,
            'recorded_by' => $request->user()->id,
            'subject_type' => $record::class,
            'subject_id' => $record->id,
            'action' => 'void',
            'original_state' => $originalState,
            'reason' => $reason,
        ]);
        AuditLog::create([
            'business_id' => $business->id,
            'actor_id' => $request->user()->id,
            'event' => 'financial_record.voided',
            'subject_type' => $record::class,
            'subject_id' => $record->id,
            'before_state' => $originalState,
            'after_state' => ['voided' => true, 'correction_id' => $correction->id],
            'reason' => $reason,
        ]);

        return $correction;
    }
}
