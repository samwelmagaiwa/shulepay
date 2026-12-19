<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a user who holds one of the given *_restricted permissions.
 *
 * A restriction is the opposite of a grant: the superadmin ticks it for a role (or a single user) on the access
 * screen to take an ability away without any code change. Superadmin is exempt, since it holds every permission
 * implicitly and must never be locked out by one. Usage: `not_restricted:attendance.view_restricted`.
 */
class EnsureNotRestricted
{
    public function handle(Request $request, Closure $next, string ...$restrictions): Response
    {
        $user = $request->user();

        if ($user && ! $user->isSuperAdmin()) {
            $held = $user->getAllPermissions()->pluck('name');

            foreach ($restrictions as $restriction) {
                if ($held->contains($restriction)) {
                    return response()->json(['message' => __('messages.access_restricted')], 403);
                }
            }
        }

        return $next($request);
    }
}
