<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * For modules that only work inside one school. The schools share a database, so a school must be
 * picked first, and a record named in the address must belong to it (route binding runs before the
 * school is known).
 */
class EnsureSchoolSelected
{
    public function handle(Request $request, Closure $next): mixed
    {
        $school = Tenant::school();
        abort_unless($school !== null, 422, __('messages.identity_select_school'));

        foreach ($request->route()->parameters() as $record) {
            abort_if($record instanceof Model && (int) $record->school_id !== (int) $school->id, 404);
        }

        return $next($request);
    }
}
