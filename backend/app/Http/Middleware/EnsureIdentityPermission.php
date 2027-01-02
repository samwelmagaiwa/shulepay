<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;

/**
 * Makes the identity ticks on the access screen binding: taking one away from a role, or from one person, takes
 * the ability away. The routes' role check stays in front, so a tick can never give a role more than it has.
 * The owner and superadmin are not restricted.
 */
class EnsureIdentityPermission
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();

        if ($user && ! $user->hasAnyRole([UserRole::Owner->value, UserRole::SuperAdmin->value])) {
            // hasPermissionTo throws for a name nobody has created yet; checkPermissionTo answers no.
            if (! $user->checkPermissionTo(self::required($request))) {
                return response()->json(['message' => __('messages.access_denied_permission')], 403);
            }
        }

        return $next($request);
    }

    private static function required(Request $request): string
    {
        $path = preg_replace('#^api/#', '', $request->path());

        return match (true) {
            in_array($request->method(), ['GET', 'HEAD'], true) && $path !== 'identity/candidates' => 'identity.view',
            (bool) preg_match('#^identity/(templates|approvals/|signature)#', $path) => 'identity.approve',
            default => 'identity.manage',
        };
    }
}
