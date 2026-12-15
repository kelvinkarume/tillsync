<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BusinessSwitchController;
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

Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');
Route::post('/business/active', BusinessSwitchController::class)->middleware('auth')->name('business.switch');
Route::get('/invitations/{token}', [TeamInvitationAcceptanceController::class, 'show'])->name('invitations.show');
Route::post('/invitations/{token}/accept', [TeamInvitationAcceptanceController::class, 'accept'])->middleware('throttle:invitation-accept')->name('invitations.accept');

Route::get('/dashboard', fn (\Illuminate\Http\Request $request) => view('welcome', [
    'business' => $request->attributes->get('currentBusiness'),
    'user' => $request->user(),
]))
    ->middleware(['auth', 'business.member'])
    ->name('dashboard');
