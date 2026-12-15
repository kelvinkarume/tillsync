<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use Illuminate\Http\JsonResponse;

class CurrencyController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name', 'symbol']),
        ]);
    }
}
