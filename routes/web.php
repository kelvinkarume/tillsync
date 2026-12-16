<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BusinessSwitchController;
use App\Http\Controllers\Admin\SubscriptionAdminController;
use App\Http\Controllers\TeamInvitationAcceptanceController;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : view('landing');
});

Route::get('/robots.txt', function () {
    $baseUrl = rtrim((string) config('app.url'), '/');
    $contents = implode("\n", [
        'User-agent: *',
        'Allow: /',
        'Disallow: /dashboard',
        'Disallow: /api/',
        'Sitemap: '.$baseUrl.'/sitemap.xml',
        '',
    ]);

    return response($contents, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->name('robots');

Route::get('/sitemap.xml', function () {
    return response()->view('seo.sitemap', [
        'url' => rtrim((string) config('app.url'), '/').'/',
        'lastModified' => date('Y-m-d', filemtime(resource_path('views/landing.blade.php'))),
    ])->header('Content-Type', 'application/xml; charset=UTF-8');
})->name('sitemap');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:register')->name('register.store');
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'createLinkRequest'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'createResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

Route::get('/email/verify', function (Request $request) {
    return $request->user()->hasVerifiedEmail()
        ? redirect()->intended(route('dashboard'))
        : response()->view('auth.verify-email');
})->middleware('auth')->name('verification.notice');

Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
    $request->fulfill();

    return redirect()->intended(route('dashboard'))->with('status', 'Email address verified.');
})->middleware(['auth', 'signed', 'throttle:6,1'])->name('verification.verify');

Route::post('/email/verification-notification', function (Request $request) {
    try {
        $request->user()->sendEmailVerificationNotification();
    } catch (Throwable $exception) {
        report($exception);

        return back()->withErrors(['email' => 'We could not send the verification email. Please try again later.']);
    }

    return back()->with('status', 'A new verification email has been sent.');
})->middleware(['auth', 'throttle:6,1'])->name('verification.send');

Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');
Route::post('/business/active', BusinessSwitchController::class)->middleware('auth')->name('business.switch');
Route::get('/invitations/{token}', [TeamInvitationAcceptanceController::class, 'show'])->name('invitations.show');
Route::post('/invitations/{token}/accept', [TeamInvitationAcceptanceController::class, 'accept'])->middleware('throttle:invitation-accept')->name('invitations.accept');

Route::get('/account-review', function (Request $request) {
    $businesses = $request->user()->businesses()->get(['businesses.id', 'businesses.name', 'businesses.approval_status', 'businesses.review_note']);

    return response()->view('auth.account-review', compact('businesses'));
})->middleware('auth')->name('account.review');

Route::prefix('/admin')->name('admin.')->middleware(['auth', 'verified', 'platform.admin'])->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\BusinessReviewController::class, 'dashboard'])->name('index');
    Route::get('/business-reviews', [\App\Http\Controllers\Admin\BusinessReviewController::class, 'index'])->name('business-reviews.index');
    Route::post('/business-reviews/{business}', [\App\Http\Controllers\Admin\BusinessReviewController::class, 'update'])->middleware('throttle:financial-write')->name('business-reviews.update');
    Route::get('/subscriptions', [SubscriptionAdminController::class, 'index'])->name('subscriptions.index');
    Route::post('/subscriptions/price', [SubscriptionAdminController::class, 'updatePrice'])->middleware('throttle:financial-write')->name('subscriptions.price');
});

Route::get('/dashboard', fn (\Illuminate\Http\Request $request) => view('welcome', [
    'business' => $request->attributes->get('currentBusiness'),
    'user' => $request->user(),
]))
    ->middleware(['auth', 'business.member', 'business.approved'])
    ->name('dashboard');
