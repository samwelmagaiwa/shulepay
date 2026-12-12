<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\School;
use App\Models\User;
use App\Support\SessionCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // Highest privilege wins when a user has multiple Spatie roles
    private const ROLE_PRIORITY = [
        'superadmin', 'owner', 'accountant',
        'head_teacher', 'headmaster', 'academic_pri', 'academic_sec',
        'teacher_pri', 'teacher_sec', 'teacher', 'academic_teacher',
        'parent',
    ];

    private function primaryRole(User $user): string
    {
        $names = $user->getRoleNames()->all();
        foreach (self::ROLE_PRIORITY as $role) {
            if (in_array($role, $names)) {
                return $role;
            }
        }

        return $names[0] ?? 'unknown';
    }

    /** Public endpoint — returns schools list for login dropdown */
    public function schools(): JsonResponse
    {
        $schools = School::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'level', 'settings']);

        return response()->json($schools->map(function ($school) {
            $branding = ($school->settings ?? [])['branding'] ?? [];
            $logoPath = $branding['logo_path'] ?? null;
            if ($logoPath) {
                $logoPath = preg_replace('#^public/#', '', $logoPath);
            }

            return [
                'id' => $school->id,
                'name' => $school->name,
                'level' => $school->level instanceof \BackedEnum ? $school->level->value : $school->level,
                'branding' => [
                    'app_name' => $branding['app_name'] ?? $school->name,
                    'app_tagline' => $branding['app_tagline'] ?? null,
                    'logo_url' => $logoPath ? '/storage/'.$logoPath : null,
                ],
            ];
        }));
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'school_id' => 'nullable|integer|exists:schools,id,is_active,1',
        ]);

        // Find user for logging purposes (even on failure)
        $foundUser = User::where('email', $request->email)->first();

        if (! Auth::attempt($request->only('email', 'password'))) {
            LoginHistory::create([
                'user_id' => $foundUser?->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'status' => 'failed',
                'attempted_at' => now(),
            ]);

            throw ValidationException::withMessages([
                'email' => [__('The email or password is incorrect.')],
            ]);
        }

        /** @var User $user */
        $user = Auth::user();

        // Block deactivated accounts immediately after credential check
        if (! $user->is_active) {
            Auth::logout();
            LoginHistory::create([
                'user_id' => $user->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'status' => 'failed',
                'attempted_at' => now(),
            ]);
            throw ValidationException::withMessages([
                'email' => [__('Your account has been blocked. Contact an administrator.')],
            ]);
        }

        // Validate selected school access BEFORE recording success
        if ($request->filled('school_id')) {
            $schoolId = (int) $request->school_id;
            if (! $user->canAccessSchool($schoolId)) {
                Auth::logout();
                LoginHistory::create([
                    'user_id' => $user->id,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'status' => 'failed',
                    'attempted_at' => now(),
                ]);
                $schoolName = School::find($schoolId)?->name ?? 'that school';
                throw ValidationException::withMessages([
                    'school_id' => [__('You do not have access to :school. Please contact your administrator.', ['school' => $schoolName])],
                ]);
            }
        }

        LoginHistory::create([
            'user_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => 'success',
            'attempted_at' => now(),
        ]);

        // If 2FA is enabled, do not issue a token yet — ask frontend to verify OTP
        if ($user->{'2fa_enabled'}) {
            Auth::logout(); // un-auth the session guard; Sanctum is stateless but guard may be set

            // The second step is bound to this sign-in by a one-time challenge; a bare user id proves nothing.
            $challenge = Str::random(64);
            Cache::put('2fa:'.hash('sha256', $challenge), $user->id, now()->addMinutes(10));

            return response()->json([
                'requires_2fa' => true,
                'challenge' => $challenge,
            ]);
        }

        $token = $user->createToken('shulepay')->plainTextToken;

        // Resolve the active school for this session
        $selectedSchoolId = $request->filled('school_id')
            ? (int) $request->school_id
            : $user->school_id;

        return SessionCookie::respond($request, [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $this->primaryRole($user),
                'school_id' => $selectedSchoolId,
                'permissions' => $user->effectivePermissions(),
                'accessible_school_ids' => $user->hasRole('superadmin') ? null : $user->allAccessibleSchoolIds(),
                'must_change_password' => (bool) $user->must_change_password,
            ],
        ], $token);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('You have been logged out.')])->withCookie(SessionCookie::forget());
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('school');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $this->primaryRole($user),
            'school_id' => $user->school_id,
            'school' => $user->school?->only(['id', 'name', 'level']),
            'permissions' => $user->effectivePermissions(),
            'accessible_school_ids' => $user->hasRole('superadmin') ? null : $user->allAccessibleSchoolIds(),
            'must_change_password' => (bool) $user->must_change_password,
        ]);
    }
}
