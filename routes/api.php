<?php

use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\BusinessSettingsController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DailyClosingController;
use App\Http\Controllers\Api\CurrencyController;
use App\Http\Controllers\Api\DarajaCallbackController;
use App\Http\Controllers\Api\DarajaStkCallbackController;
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
Route::post('/daraja/stk/callback', DarajaStkCallbackController::class)
    ->middleware('throttle:600,1')
    ->name('daraja.stk.callback');

Route::middleware(['auth:sanctum', 'throttle:api', 'date.range'])->group(function () {
    Route::get('/currencies', [CurrencyController::class, 'index']);
    Route::get('/businesses/{business}/subscription', [SubscriptionController::class, 'show'])->middleware(['business.owner', 'business.approved']);
    Route::post('/businesses/{business}/subscription/payments/stk', [SubscriptionController::class, 'pay'])->middleware(['business.owner', 'business.approved', 'throttle:financial-write']);
    Route::get('/businesses', [BusinessController::class, 'index']);

    Route::prefix('/businesses/{business}')
        ->middleware(['business.member', 'business.approved'])
        ->group(function () {
            Route::get('/settings', [BusinessSettingsController::class, 'show'])->middleware('business.role:owner,manager');
            Route::patch('/settings', [BusinessSettingsController::class, 'update'])->middleware(['business.role:owner,manager', 'throttle:financial-write']);
            Route::get('/dashboard', [DashboardController::class, 'show']);
            Route::get('/payment-channels', [PaymentChannelController::class, 'index']);
            Route::post('/payment-channels', [PaymentChannelController::class, 'store'])->middleware(['business.role:owner,manager', 'throttle:financial-write']);
            Route::patch('/payment-channels/{channel}', [PaymentChannelController::class, 'update'])->middleware(['business.role:owner,manager', 'throttle:financial-write']);
            Route::post('/payment-channels/{channel}/register-daraja-callbacks', [PaymentChannelController::class, 'registerDarajaCallbacks'])->middleware(['business.role:owner,manager', 'throttle:financial-write']);
            Route::get('/payment-channels/{channel}/daraja-callback-urls', [PaymentChannelController::class, 'darajaCallbackUrls'])->middleware('business.role:owner,manager');
            Route::get('/sales', [SaleController::class, 'index']);
            Route::post('/sales', [SaleController::class, 'store'])->middleware('throttle:financial-write');
            Route::post('/sales/{sale}/void', [FinancialCorrectionController::class, 'sale'])->middleware(['business.role:owner,manager,accountant', 'throttle:financial-write']);
            Route::get('/transactions', [FinancialTransactionController::class, 'index']);
            Route::post('/transactions', [FinancialTransactionController::class, 'store'])->middleware('throttle:financial-write');
            Route::post('/transactions/{transaction}/void', [FinancialCorrectionController::class, 'transaction'])->middleware(['business.role:owner,manager,accountant', 'throttle:financial-write']);
            Route::post('/reconciliation/run', [ReconciliationController::class, 'run'])->middleware(['business.role:owner,manager,accountant', 'throttle:financial-write']);
            Route::get('/reconciliation', [ReconciliationController::class, 'index']);
            Route::get('/expenses', [ExpenseController::class, 'index']);
            Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('throttle:financial-write');
            Route::post('/expenses/{expense}/void', [FinancialCorrectionController::class, 'expense'])->middleware('business.role:owner,manager,accountant');
            Route::get('/daily-closing', [DailyClosingController::class, 'show']);
            Route::post('/daily-closing', [DailyClosingController::class, 'store'])->middleware(['business.role:owner,manager,accountant', 'throttle:financial-write']);
            Route::get('/reports', [ReportController::class, 'show']);
            Route::get('/activity-log', [AuditLogController::class, 'index']);
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->middleware('throttle:financial-write');
            Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->middleware('throttle:financial-write');
            Route::get('/team-members', [TeamMemberController::class, 'index']);
            Route::post('/team-members', [TeamMemberController::class, 'store'])->middleware(['business.role:owner,manager', 'throttle:financial-write']);
            Route::patch('/team-members/{user}', [TeamMemberController::class, 'update'])->middleware(['business.role:owner,manager', 'throttle:financial-write']);
            Route::delete('/team-members/{user}', [TeamMemberController::class, 'destroy'])->middleware(['business.role:owner,manager', 'throttle:financial-write']);
            Route::get('/team-invitations', [TeamInvitationController::class, 'index'])->middleware('business.role:owner,manager');
            Route::post('/team-invitations', [TeamInvitationController::class, 'store'])->middleware(['business.role:owner,manager', 'throttle:financial-write']);
            Route::delete('/team-invitations/{invitation}', [TeamInvitationController::class, 'destroy'])->middleware(['business.role:owner,manager', 'throttle:financial-write']);
            Route::post('/transactions/{transaction}/match', [ReconciliationController::class, 'match'])->middleware(['business.role:owner,manager,accountant', 'throttle:financial-write']);
        });
});
