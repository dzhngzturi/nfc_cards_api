<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;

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
        RateLimiter::for('public-card-lead', function (Request $request) {
            $uid = $request->route('uid') ?? 'unknown-card';
            $ip  = $request->ip() ?? 'unknown-ip';
            return Limit::perMinute(60)->by("lead|{$uid}|{$ip}");
        });

        RateLimiter::for('card-events', function (Request $request) {
            $uid = $request->route('uid') ?? 'unknown-card';
            $ip = $request->ip() ?? 'unknown-ip';

            return Limit::perMinute(60)
                ->by("event|{$uid}|{$ip}");
        });

        RateLimiter::for('orders', function (Request $request) {
            return [
                // примерно: 10 поръчки / 10 мин на IP
                Limit::perMinutes(10, 10)->by($request->ip()),
            ];
        });
    }
}
