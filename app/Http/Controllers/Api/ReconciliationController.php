<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReconciliationController extends Controller
{
    public function run(Request $request, ReconciliationService $reconciliation): JsonResponse
    {
        return response()->json([
            'data' => $reconciliation->reconcile($request->attributes->get('currentBusiness')),
        ]);
    }
}
