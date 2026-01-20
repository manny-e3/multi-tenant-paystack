<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TenantRateLimiter
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $appId = $request->input('app_id');

        if (!$appId) {
            return $next($request);
        }

        // Get tenant
        $tenant = \App\Models\Tenant::where('app_identifier', $appId)->first();

        if (!$tenant) {
            return $next($request);
        }

        // Get rate limit for this tenant (default 60 per minute)
        $limit = $tenant->rate_limit_per_minute ?? 60;

        // Create rate limiter key
        $key = 'tenant:' . $tenant->id;

        // Check rate limit
        $rateLimiter = app(\Illuminate\Cache\RateLimiter::class);

        if ($rateLimiter->tooManyAttempts($key, $limit)) {
            $seconds = $rateLimiter->availableIn($key);

            return response()->json([
                'status' => false,
                'message' => 'Too many requests. Please try again in ' . $seconds . ' seconds.',
                'retry_after' => $seconds,
            ], 429);
        }

        $rateLimiter->hit($key, 60); // 60 seconds window

        $response = $next($request);

        // Add rate limit headers
        $response->headers->add([
            'X-RateLimit-Limit' => $limit,
            'X-RateLimit-Remaining' => max(0, $limit - $rateLimiter->attempts($key)),
        ]);

        return $response;
    }
}
