<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class RateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('auth-login', function (Request $request) {
            $ip = $request->ip() ?? 'unknown-ip';
            $input = $request->input('email');
            $email = is_string($input) && strlen($input) <= 1024
                ? Str::lower(trim($input))
                : '';

            return [
                Limit::perMinute(10)->by('ip:' . $ip),
                Limit::perMinute(5)->by('email-ip:' . hash('sha256', $email . '|' . $ip)),
            ];
        });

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
