<?php

use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\BusinessSettingsController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DailyClosingController;
use App\Http\Controllers\Api\DarajaCallbackController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\FinancialTransactionController;
use App\Http\Controllers\Api\FinancialCorrectionController;
use App\Http\Controllers\Api\PaymentChannelController;
use App\Http\Controllers\Api\ReconciliationController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\TeamMemberController;
use App\Http\Controllers\Api\TeamInvitationController;
use Illuminate\Support\Facades\Route;

Route::post('/daraja/c2b/{channel}/{signature}/{kind}', DarajaCallbackController::class)
    ->whereNumber('channel')
    ->where('signature', '[a-f0-9]{64}')
    ->whereIn('kind', ['validation', 'confirmation'])
    ->middleware('throttle:600,1')
    ->name('daraja.c2b.callback');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/businesses', [BusinessController::class, 'index']);

    Route::prefix('/businesses/{business}')
        ->middleware('business.member')
        ->group(function () {
            Route::get('/settings', [BusinessSettingsController::class, 'show'])->middleware('business.role:owner,manager');
            Route::patch('/settings', [BusinessSettingsController::class, 'update'])->middleware('business.role:owner,manager');
            Route::get('/dashboard', [DashboardController::class, 'show']);
            Route::get('/payment-channels', [PaymentChannelController::class, 'index']);
            Route::post('/payment-channels', [PaymentChannelController::class, 'store'])->middleware('business.role:owner,manager');
            Route::patch('/payment-channels/{channel}', [PaymentChannelController::class, 'update'])->middleware('business.role:owner,manager');
            Route::get('/payment-channels/{channel}/daraja-callback-urls', [PaymentChannelController::class, 'darajaCallbackUrls']);
            Route::get('/sales', [SaleController::class, 'index']);
            Route::post('/sales', [SaleController::class, 'store']);
            Route::post('/sales/{sale}/void', [FinancialCorrectionController::class, 'sale'])->middleware('business.role:owner,manager,accountant');
            Route::get('/transactions', [FinancialTransactionController::class, 'index']);
            Route::post('/transactions', [FinancialTransactionController::class, 'store']);
            Route::post('/transactions/{transaction}/void', [FinancialCorrectionController::class, 'transaction'])->middleware('business.role:owner,manager,accountant');
            Route::post('/reconciliation/run', [ReconciliationController::class, 'run'])->middleware('business.role:owner,manager,accountant');
            Route::get('/reconciliation', [ReconciliationController::class, 'index']);
            Route::get('/expenses', [ExpenseController::class, 'index']);
            Route::post('/expenses', [ExpenseController::class, 'store']);
            Route::post('/expenses/{expense}/void', [FinancialCorrectionController::class, 'expense'])->middleware('business.role:owner,manager,accountant');
            Route::get('/daily-closing', [DailyClosingController::class, 'show']);
            Route::post('/daily-closing', [DailyClosingController::class, 'store'])->middleware('business.role:owner,manager,accountant');
            Route::get('/reports', [ReportController::class, 'show']);
            Route::get('/subscription', [SubscriptionController::class, 'show'])->middleware('business.role:owner');
            Route::get('/activity-log', [AuditLogController::class, 'index']);
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
            Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
            Route::get('/team-members', [TeamMemberController::class, 'index']);
            Route::post('/team-members', [TeamMemberController::class, 'store'])->middleware('business.role:owner,manager');
            Route::patch('/team-members/{user}', [TeamMemberController::class, 'update'])->middleware('business.role:owner,manager');
            Route::delete('/team-members/{user}', [TeamMemberController::class, 'destroy'])->middleware('business.role:owner,manager');
            Route::get('/team-invitations', [TeamInvitationController::class, 'index'])->middleware('business.role:owner,manager');
            Route::post('/team-invitations', [TeamInvitationController::class, 'store'])->middleware('business.role:owner,manager');
            Route::delete('/team-invitations/{invitation}', [TeamInvitationController::class, 'destroy'])->middleware('business.role:owner,manager');
            Route::post('/transactions/{transaction}/match', [ReconciliationController::class, 'match'])->middleware('business.role:owner,manager,accountant');
        });
});
