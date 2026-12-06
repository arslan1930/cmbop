<?php

namespace App\Http\Middleware;

use App\Support\AiCrawlers;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests as Middleware;
use Symfony\Component\HttpFoundation\Response;

class ThrottleRequests extends Middleware
{
    /**
     * @param  Request  $request
     * @param  int|string  $maxAttempts
     * @param  float|int  $decayMinutes
     * @return Response
     */
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        if (class_exists(AiCrawlers::class)
            && method_exists(AiCrawlers::class, 'shouldBypassThrottle')
            && AiCrawlers::shouldBypassThrottle($request)) {
            return $next($request);
        }

        // Illuminate treats named limiters (throttle:login) only when exactly
        // three arguments are forwarded. Passing the defaults breaks advertiser-api.
        if (func_num_args() === 3) {
            return parent::handle($request, $next, $maxAttempts);
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }
}
