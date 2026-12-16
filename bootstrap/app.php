<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\EnsureBusinessMembership;
use App\Http\Middleware\EnsureBusinessApproved;
use App\Http\Middleware\EnsureBusinessOwner;
use App\Http\Middleware\EnsureBusinessRole;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ValidateDateRange;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->alias([
            'business.member' => EnsureBusinessMembership::class,
            'business.owner' => EnsureBusinessOwner::class,
            'business.approved' => EnsureBusinessApproved::class,
            'business.role' => EnsureBusinessRole::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'date.range' => ValidateDateRange::class,
        ]);
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
