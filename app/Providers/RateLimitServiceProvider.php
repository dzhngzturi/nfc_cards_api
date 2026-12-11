<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class RateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('public-card-lead', function (Request $request) {
            $uid = $request->route('uid') ?? 'unknown-card';
            $ip = $request->ip() ?? 'unknown-ip';

            return Limit::perMinute(60)
                ->by("lead|{$uid}|{$ip}");
        });

        RateLimiter::for('card-events', function (Request $request) {
            $uid = $request->route('uid') ?? 'unknown-card';
            $ip = $request->ip() ?? 'unknown-ip';

            return Limit::perMinute(60)
                ->by("event|{$uid}|{$ip}");
        });

        RateLimiter::for('orders', function (Request $request) {
            return [
                Limit::perMinutes(10, 10)
                    ->by($request->ip()),
            ];
        });
    }
}
