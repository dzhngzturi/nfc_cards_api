<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * Define your route model bindings, pattern filters, etc.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        // ✅ LEADS: 60 / minute (по card uid + ip)
        RateLimiter::for('public-card-lead', function (Request $request) {
            $uid = $request->route('uid') ?? 'unknown-card';
            $ip  = $request->ip() ?? 'unknown-ip';

            return Limit::perMinute(60)->by("lead|{$uid}|{$ip}");
        });

        // ✅ EVENTS: 60 / minute (по card uid + ip + session_id)
        RateLimiter::for('card-events', function (Request $request) {
            $uid = $request->route('uid') ?? 'unknown-card';
            $ip  = $request->ip() ?? 'unknown-ip';
            $session = $request->input('session_id') ?: 'no-session';

            return Limit::perMinute(60)->by("event|{$uid}|{$ip}|{$session}");
        });
    }


    
    
}
