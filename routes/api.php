<?php

use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FinancialTransactionController;
use App\Http\Controllers\Api\ReconciliationController;
use App\Http\Controllers\Api\SaleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/businesses', [BusinessController::class, 'index']);

    Route::prefix('/businesses/{business}')
        ->middleware('business.member')
        ->group(function () {
            Route::get('/dashboard', [DashboardController::class, 'show']);
            Route::get('/sales', [SaleController::class, 'index']);
            Route::post('/sales', [SaleController::class, 'store']);
            Route::get('/transactions', [FinancialTransactionController::class, 'index']);
            Route::post('/transactions', [FinancialTransactionController::class, 'store']);
            Route::post('/reconciliation/run', [ReconciliationController::class, 'run']);
        });
});
