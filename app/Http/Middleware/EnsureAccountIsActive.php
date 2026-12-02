<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user(), 401);
        abort_unless($request->user()->is_active, 403, 'Account disabled.');
        return $next($request);
    }
}
