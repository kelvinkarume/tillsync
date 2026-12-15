<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $trustedProxies = config('tillsync.trusted_proxies', []);
        if ($trustedProxies !== []) {
            TrustProxies::at($trustedProxies);
        }

        if (config('app.env') === 'production') {
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme('https');
        }

        RateLimiter::for('login', function (Request $request) {
            $identity = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by('login:'.hash('sha256', $request->ip().'|'.$identity)),
                Limit::perHour(40)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(2)->by('register-minute:'.$request->ip()),
            Limit::perHour(5)->by('register-hour:'.$request->ip()),
        ]);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by('api-user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('financial-write', fn (Request $request) => Limit::perMinute(30)
            ->by('financial-write:'.($request->user()?->getAuthIdentifier() ?? $request->ip()).':'.($request->route('business') ?? 'none')));

        RateLimiter::for('invitation-accept', fn (Request $request) => Limit::perMinute(10)
            ->by('invitation-accept:'.$request->ip()));
    }
}
