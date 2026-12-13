<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rate limits for the Fortify forms that Fortify does not limit itself
 * (login, two-factor and passkeys already have limiters in FortifyServiceProvider).
 *
 *   sign up:               5 per hour per IP     (stops mass account creation for free credit)
 *   password reset email:  5 per hour per IP     (stops mail flooding; the answer is the same for unknown emails)
 *   reset password submit: 10 per hour per IP
 */
class ThrottleAuthForms
{
    /** route name => [max attempts, decay seconds] */
    private const LIMITS = [
        'register.store' => [5, 3600],
        'password.email' => [5, 3600],
        'password.update' => [10, 3600],
    ];

    public function __construct(private RateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route()?->getName();

        if (! $request->isMethod('post') || ! isset(self::LIMITS[$route])) {
            return $next($request);
        }

        [$maxAttempts, $decaySeconds] = self::LIMITS[$route];
        $key = "auth-form:{$route}:".$request->ip();

        if ($this->limiter->tooManyAttempts($key, $maxAttempts)) {
            throw new ThrottleRequestsException('Too many attempts. Please try again later.', headers: [
                'Retry-After' => $this->limiter->availableIn($key),
            ]);
        }

        $this->limiter->hit($key, $decaySeconds);

        return $next($request);
    }
}
