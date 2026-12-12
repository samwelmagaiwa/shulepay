<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The sign-in token carried in an HttpOnly cookie instead of in the page's JavaScript.
 *
 * A token kept in localStorage can be read, and stolen, by any script that runs on the page. A cookie marked
 * HttpOnly cannot be read by scripts at all; the browser attaches it by itself. The token is still a Sanctum
 * personal access token, so revoking, expiry and "deactivated account" work exactly as before.
 *
 * Only the browser app asks for this (header X-Auth-Mode: cookie). Other clients keep getting the token in the
 * response body and send it as a Bearer header, as before.
 */
final class SessionCookie
{
    public const NAME = 'shulepay_session';

    public const MODE_HEADER = 'X-Auth-Mode';

    /** Same lifetime as the token (config/sanctum.php expiration, in minutes). */
    private static function minutes(): int
    {
        return (int) (config('sanctum.expiration') ?: 60 * 24 * 7);
    }

    public static function requested(Request $request): bool
    {
        return strtolower((string) $request->header(self::MODE_HEADER)) === 'cookie';
    }

    /**
     * Put the token in the cookie and keep it out of the body, when the browser app asked for that;
     * otherwise leave the body as it was.
     *
     * @param  array<string, mixed>  $body
     */
    public static function respond(Request $request, array $body, string $token): JsonResponse
    {
        if (! self::requested($request)) {
            return response()->json(['token' => $token] + $body);
        }

        return response()->json($body)->withCookie(self::make($request, $token));
    }

    public static function make(Request $request, string $token): Cookie
    {
        return new Cookie(
            name: self::NAME,
            value: $token,
            expire: now()->addMinutes(self::minutes()),
            path: '/api',
            domain: null,
            secure: $request->isSecure() || app()->isProduction(),
            httpOnly: true,
            raw: false,
            sameSite: Cookie::SAMESITE_STRICT,
        );
    }

    /** An already-expired cookie of the same name and path, which makes the browser drop it. */
    public static function forget(): Cookie
    {
        return new Cookie(self::NAME, '', 1, '/api', null, app()->isProduction(), true, false, Cookie::SAMESITE_STRICT);
    }
}
