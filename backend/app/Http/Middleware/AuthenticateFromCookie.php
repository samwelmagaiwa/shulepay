<?php

namespace App\Http\Middleware;

use App\Support\SessionCookie;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the HttpOnly session cookie stand in for the Authorization header, so Sanctum sees an ordinary Bearer token.
 *
 * - An explicit Authorization header always wins; the cookie is then ignored.
 * - A cookie-authenticated request that changes data must carry X-Requested-With. A page on another site cannot add
 *   that header without a CORS preflight, which this API refuses, so it is the guard against forged requests; the
 *   cookie's SameSite=Strict is the first line, this is the second.
 */
class AuthenticateFromCookie
{
    private const SAFE = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie(SessionCookie::NAME);

        if (! is_string($token) || $token === '' || $request->bearerToken()) {
            return $next($request);
        }

        if (! in_array($request->method(), self::SAFE, true) && ! $request->headers->has('X-Requested-With')) {
            return response()->json(['message' => __('Request refused.')], 419);
        }

        $request->headers->set('Authorization', 'Bearer '.$token);

        return $next($request);
    }
}
