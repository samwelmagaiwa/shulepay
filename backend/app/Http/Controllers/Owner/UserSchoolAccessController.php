<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class UserSchoolAccessController extends Controller
{
    /** GET /user-school-access/{user} — list accessible schools for a user */
    public function show(User $user): JsonResponse
    {
        $this->authorizeTarget($user);

        $schools = $user->accessibleSchools()->select('schools.id', 'schools.name', 'schools.level')->get();

        return response()->json([
            'user_id' => $user->id,
            'primary_school_id' => $user->school_id,
            'has_multi_school' => $user->hasPermissionTo('multi_school'),
            'accessible_schools' => $schools,
        ]);
    }

    /** POST /user-school-access — grant access to a school */
    public function grant(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'school_id' => 'required|exists:schools,id',
        ]);

        $user = User::findOrFail($data['user_id']);
        $school = School::findOrFail($data['school_id']);

        // Owners may only grant access to schools they themselves can access
        $actor = auth()->user();
        if (! $actor->hasRole('superadmin') && ! $actor->canAccessSchool($school->id)) {
            return response()->json(['message' => __('You do not have access to grant access to this school.')], 403);
        }
        $this->authorizeTarget($user);

        // Ensure multi_school is not in forbidden_permissions (would block the permission check)
        $forbidden = $user->forbidden_permissions ?? [];
        if (in_array('multi_school', $forbidden, true)) {
            $user->forbidden_permissions = array_values(array_diff($forbidden, ['multi_school']));
            $user->save();
        }

        // Ensure the user has the multi_school permission
        if (! $user->spatieHasPermissionTo('multi_school')) {
            $perm = Permission::firstOrCreate(['name' => 'multi_school', 'guard_name' => 'web']);
            $user->givePermissionTo($perm);
            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        }

        // Add the school access (ignore if already exists)
        $user->accessibleSchools()->syncWithoutDetaching([$school->id]);

        AuditLogger::log('user.school_access_granted', $user, [
            'school_id' => $school->id, 'school_name' => $school->name,
        ]);

        return response()->json([
            'message' => __("Access to school ':school' granted to :user.", ['school' => $school->name, 'user' => $user->name]),
            'has_multi_school' => true,
            'accessible_schools' => $user->accessibleSchools()->select('schools.id', 'schools.name', 'schools.level')->get(),
        ]);
    }

    /** DELETE /user-school-access/{user}/{school} — revoke access to a school */
    public function revoke(User $user, School $school): JsonResponse
    {
        $actor = auth()->user();
        if (! $actor->isSuperAdmin() && ! $actor->canAccessSchool($school->id)) {
            return response()->json(['message' => __('You do not have access to grant access to this school.')], 403);
        }
        $this->authorizeTarget($user);

        $user->accessibleSchools()->detach($school->id);

        // If no extra schools remain and primary school covers it, revoke the permission
        $remaining = $user->accessibleSchools()->count();
        if ($remaining === 0) {
            $user->revokePermissionTo('multi_school');
            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        }

        AuditLogger::log('user.school_access_revoked', $user, [
            'school_id' => $school->id, 'school_name' => $school->name,
        ]);

        $hasMulti = $remaining > 0;

        return response()->json([
            'message' => __("Access to school ':school' revoked from :user.", ['school' => $school->name, 'user' => $user->name]),
            'has_multi_school' => $hasMulti,
            'accessible_schools' => $user->accessibleSchools()->select('schools.id', 'schools.name', 'schools.level')->get(),
        ]);
    }

    /**
     * An owner may only change school access for staff whose own school they can act on, and never for a
     * superadmin. Without this an owner could revoke anyone's access anywhere, or pull a stranger into their school.
     */
    private function authorizeTarget(User $user): void
    {
        $actor = auth()->user();
        if ($actor->isSuperAdmin()) {
            return;
        }

        abort_if($user->isSuperAdmin(), 403, __('Forbidden.'));
        abort_unless($user->school_id && $actor->canAccessSchool((int) $user->school_id), 403, __('Forbidden.'));
    }
}
