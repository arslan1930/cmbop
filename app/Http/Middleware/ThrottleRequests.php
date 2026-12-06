<?php

namespace App\Http\Middleware;

use App\Support\AiCrawlers;
use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests as Middleware;

class ThrottleRequests extends Middleware
{
    /**
     * @param  \Illuminate\Http\Request  $request
     * @param  int|string  $maxAttempts
     * @param  float|int  $decayMinutes
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        if (class_exists(AiCrawlers::class)
            && method_exists(AiCrawlers::class, 'shouldBypassThrottle')
            && AiCrawlers::shouldBypassThrottle($request)) {
            return $next($request);
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }
}
