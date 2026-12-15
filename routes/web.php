<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\BusinessSwitchController;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:5,1')->name('register.store');
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
});

Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');
Route::post('/business/active', BusinessSwitchController::class)->middleware('auth')->name('business.switch');

Route::get('/dashboard', fn (\Illuminate\Http\Request $request) => view('welcome', [
    'business' => $request->attributes->get('currentBusiness'),
    'user' => $request->user(),
]))
    ->middleware(['auth', 'business.member'])
    ->name('dashboard');
