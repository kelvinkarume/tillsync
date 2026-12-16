<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\ReconciliationService;
use App\Support\DateRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class SaleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $business = $request->attributes->get('currentBusiness');
        [$start, $end] = DateRange::forBusiness($request, $business);

        return response()->json($business->sales()->with(['financialTransactions:id,sale_id,status', 'financialTransactions.correction', 'correction'])
            ->whereBetween('sold_at', [$start, $end])
            ->latest('sold_at')->paginate(25));
    }

    public function store(Request $request, ReconciliationService $reconciliation): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $validated = $request->validate([
            'reference' => [
                'required', 'string', 'max:100',
                Rule::unique('sales', 'reference')->where(fn (Builder $query) => $query->where('business_id', $business->id)),
            ],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'customer_name' => ['nullable', 'string', 'max:160'],
            'sold_at' => ['required', 'date', 'before_or_equal:now'],
        ]);

        $sale = DB::transaction(function () use ($business, $validated, $request, $reconciliation) {
            $lockedBusiness = Business::query()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            $sale = $lockedBusiness->sales()->create([
                ...$validated,
                'recorded_by' => $request->user()->id,
                'currency' => $lockedBusiness->currency,
            ]);
            $reconciliation->reconcile($lockedBusiness);

            return $sale->load('financialTransactions:id,sale_id,status');
        });

        return response()->json(['data' => $sale], 201);
    }
}
