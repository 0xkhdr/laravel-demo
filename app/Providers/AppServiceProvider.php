<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('guest-token', fn (Request $request) => Limit::perMinute(config('api.guest_token_rate_limit'))->by($request->ip()));
        RateLimiter::for('account-auth', fn (Request $request) => [
            Limit::perMinute(config('api.account_auth_rate_limit'))->by($request->ip()),
            Limit::perMinute(config('api.account_auth_rate_limit'))->by($request->ip().':'.strtolower($request->input('email', ''))),
        ]);

        // Restrict Horizon dashboard access in non-local environments
        Horizon::auth(function ($request) {
            return app()->environment('local');
        });
    }
}
