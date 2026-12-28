<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only the platform operator into Horizon, with a login from the
 * environment. Being the owner of an organization gives no access.
 */
class HorizonOperatorAccess
{
    public const VERIFIED = 'horizon_operator';

    private const MAX_FAILURES = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $username = (string) config('horizon.operator.username');
        $hash = (string) config('horizon.operator.password_hash');

        abort_if(
            $username === '' || $hash === '',
            403,
            'The Horizon operator is not set up.'
        );

        // Before asking, or the password would be sent unencrypted.
        abort_if(
            app()->isProduction() && ! $request->isSecure(),
            403,
            'Horizon needs HTTPS.'
        );

        $limit = 'horizon-operator:'.$request->ip();

        abort_if(
            RateLimiter::tooManyAttempts($limit, self::MAX_FAILURES),
            429
        );

        // Both are always checked, so the time tells nothing about the name.
        $knownName = hash_equals($username, (string) $request->getUser());
        $knownPassword = password_verify((string) $request->getPassword(), $hash);

        if ($knownName && $knownPassword) {
            $request->attributes->set(self::VERIFIED, true);

            return $next($request);
        }

        // Browsers first ask without a login, which is not a wrong guess.
        if ($request->getUser() !== null) {
            RateLimiter::hit($limit);
        }

        return response('Unauthorized.', 401, [
            'WWW-Authenticate' => 'Basic realm="Horizon", charset="UTF-8"',
        ]);
    }
}
