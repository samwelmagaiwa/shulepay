<?php

namespace App\Http\Controllers\Owner;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\AccountActivationService;
use App\Services\Exam\ExamScope;
use App\Services\Exam\TeacherAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    // Roles available for any school level
    private const ROLES_ALL = ['owner', 'accountant', 'teacher'];

    // Roles restricted to primary schools only
    private const ROLES_PRIMARY = ['teacher_pri', 'academic_pri', 'head_teacher'];

    // Roles restricted to secondary schools only
    private const ROLES_SECONDARY = ['teacher_sec', 'academic_sec', 'headmaster'];

    public function __construct(private readonly TeacherAssignmentService $assignments) {}

    private function allAllowedRoles(): array
    {
        return array_merge(self::ROLES_ALL, self::ROLES_PRIMARY, self::ROLES_SECONDARY);
    }

    private function validateRoleForSchool(string $role, ?int $schoolId): void
    {
        $school = School::find($schoolId);
        $level = $school?->level?->value;

        if (in_array($role, self::ROLES_PRIMARY) && $level !== 'primary') {
            throw ValidationException::withMessages([
                'role' => __("Role ':role' is only allowed for primary schools.", ['role' => $role]),
            ]);
        }

        if (in_array($role, self::ROLES_SECONDARY) && $level !== 'secondary') {
            throw ValidationException::withMessages([
                'role' => __("Role ':role' is only allowed for secondary schools.", ['role' => $role]),
            ]);
        }
    }

    public function index(Request $request): JsonResponse
    {
        $authUser = auth()->user();

        // Respect the active school from the nav switcher (X-School-Id header)
        $activeSchool = app()->bound('active_school') ? app('active_school') : null;
        $schoolId = $activeSchool?->id ?? $authUser->school_id;

        // Superadmin with no active school → show all staff across all schools
        if ($authUser->hasRole('superadmin') && ! $activeSchool) {
            $users = User::with(['roles', 'school:id,name', ...$this->teachingRelations()])
                ->withCount('accessibleSchools')
                ->whereHas('roles', fn ($q) => $q->whereIn('name', $this->allAllowedRoles()))
                ->orderBy('name')
                ->paginate(100);
        } else {
            $users = User::with(['roles', 'school:id,name', ...$this->teachingRelations()])
                ->withCount('accessibleSchools')
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->whereHas('roles', fn ($q) => $q->whereIn('name', $this->allAllowedRoles()))
                ->orderBy('name')
                ->paginate(100);
        }

        // Map accessible_schools_count → multi_school_count for clarity
        $users->getCollection()->transform(function ($u) {
            $u->multi_school_count = $u->accessible_schools_count ?? 0;

            return $this->present($u);
        });

        return response()->json($users);
    }

    /** The classes and subjects that can be given to a teacher of one school (for the staff form). */
    public function teachingOptions(Request $request): JsonResponse
    {
        $schoolId = $this->schoolForNewStaff($request);

        $classes = SchoolClass::query()
            ->where('school_id', $schoolId)
            ->with(['subjects' => fn ($q) => $q->withoutGlobalScope('school')->select('subjects.id', 'subjects.name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json([
            'classes' => $classes->map(fn (SchoolClass $class) => [
                'id' => $class->id,
                'label' => ExamScope::classLabel($class),
                'subject_ids' => $class->subjects->pluck('id')->values()->all(),
            ]),
            'subjects' => $classes->flatMap->subjects
                ->unique('id')
                ->sortBy('name')
                ->map(fn (Subject $subject) => ['id' => $subject->id, 'name' => $subject->name])
                ->values(),
        ]);
    }

    /**
     * Which school a new staff member belongs to. A superadmin chooses it (on the form, else the
     * school being viewed); everybody else adds staff to their own school only.
     */
    private function schoolForNewStaff(Request $request): int
    {
        $actor = $request->user();
        $schoolId = $actor->school_id;

        if ($actor->isSuperAdmin()) {
            $request->validate(['school_id' => 'nullable|integer|exists:schools,id']);
            $schoolId = $request->input('school_id')
                ?: (app()->bound('active_school') ? app('active_school')->id : $actor->school_id);
        }

        if (! $schoolId) {
            throw ValidationException::withMessages(['school_id' => __('messages.staff_needs_school')]);
        }

        return (int) $schoolId;
    }

    /** @return array<string, array<int, string>> */
    private function assignmentRules(): array
    {
        return [
            'assignments' => ['sometimes', 'array', 'max:500'],
            'assignments.*.school_class_id' => ['required', 'integer'],
            'assignments.*.subject_id' => ['required', 'integer'],
        ];
    }

    /**
     * The classes and subjects to store for someone in $role at $schoolId, validated. A classroom
     * teacher must be given at least one as soon as the school has subjects to give; heads and
     * coordinators may have none.
     *
     * Null means there is nothing to store: not a teaching role.
     */
    private function teachingPairs(string $role, ?int $schoolId, ?array $given): ?Collection
    {
        if (! in_array($role, UserRole::assignableRoles(), true)) {
            return null;
        }

        $pairs = $this->assignments->validPairs(
            $given ?? [],
            SchoolClass::query()->where('school_classes.school_id', $schoolId ?? 0),
        );

        $required = in_array($role, UserRole::classroomRoles(), true);
        if ($pairs->isEmpty() && $required && $schoolId && $this->assignments->hasAssignableSubjects($schoolId)) {
            throw ValidationException::withMessages(['assignments' => __('messages.teacher_needs_assignment')]);
        }

        return $pairs;
    }

    /** Loaded whatever school is picked in the header: the assignments belong to the person. */
    private function teachingRelations(): array
    {
        return [
            'teachingAssignments.schoolClass',
            'teachingAssignments.subject' => fn ($q) => $q->withoutGlobalScope('school'),
        ];
    }

    /** A staff member with their classes and subjects in a flat, labelled list. */
    private function present(User $user): User
    {
        $user->setAttribute('teaching', $user->teachingAssignments
            ->filter(fn ($a) => $a->schoolClass && $a->subject)
            ->map(fn ($a) => [
                'school_class_id' => $a->school_class_id,
                'subject_id' => $a->subject_id,
                'class' => ExamScope::classLabel($a->schoolClass),
                'subject' => $a->subject->name,
            ])
            ->values()
            ->all());

        return $user->makeHidden('teachingAssignments');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|string|max:20',
            'role' => 'required|string|in:'.implode(',', $this->allAllowedRoles()),
        ] + $this->assignmentRules());

        $schoolId = $this->schoolForNewStaff($request);

        $this->validateRoleForSchool($data['role'], $schoolId);
        $pairs = $this->teachingPairs($data['role'], $schoolId, $data['assignments'] ?? null);

        // Account, role and classes together: never a teacher left half set up.
        $user = DB::transaction(function () use ($data, $schoolId, $pairs) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Str::random(40),
                'must_change_password' => true,
                'school_id' => $schoolId,
                'phone' => $data['phone'] ?? null,
            ]);
            $user->syncRoles([$data['role']]);
            if ($pairs !== null) {
                $this->assignments->replace($user, $pairs);
            }

            return $user;
        });

        // no password is handed out: the account is activated with a code sent by SMS
        $smsSent = app(AccountActivationService::class)->issue($user);

        AuditLogger::log('user_created', $user, [
            'after' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $data['role'],
                'school_id' => $schoolId,
                'classes' => $pairs?->count() ?? 0,
            ],
        ]);

        $user->load(['roles', ...$this->teachingRelations()]);

        return response()->json($this->present($user)->toArray() + ['activation_sms_sent' => $smsSent], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorizeManage($user);

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|email|unique:users,email,'.$user->id,
            'password' => 'sometimes|required|string|min:8',
            'phone' => 'nullable|string|max:20',
            'role' => 'sometimes|required|string|in:'.implode(',', $this->allAllowedRoles()),
        ] + $this->assignmentRules());

        // Everything is checked before anything is written.
        $role = $data['role'] ?? $user->roles->first()?->name;
        $roleChanges = isset($data['role']) && ! $user->hasRole($data['role']);
        if ($roleChanges) {
            $this->validateRoleForSchool($data['role'], $user->school_id);
        }
        $pairs = null;
        if ($role && (array_key_exists('assignments', $data) || $roleChanges)) {
            $pairs = $this->teachingPairs($role, $user->school_id, $data['assignments']
                ?? $user->teachingAssignments()->get(['school_class_id', 'subject_id'])->toArray());
        }
        // Somebody who stops teaching keeps no classes behind.
        $stopsTeaching = $roleChanges && ! in_array($role, UserRole::assignableRoles(), true);

        $before = $user->only(['name', 'email', 'school_id']);

        if (isset($data['name'])) {
            $user->name = $data['name'];
        }
        if (isset($data['email'])) {
            $user->email = $data['email'];
        }
        if (isset($data['password'])) {
            $user->password = Hash::make($data['password']);
            $user->must_change_password = true;
            $passwordReset = true;
        }
        if (isset($data['phone'])) {
            $user->phone = $data['phone'];
        }
        DB::transaction(function () use ($user, $data, $pairs, $stopsTeaching) {
            $user->save();
            if (isset($data['role'])) {
                $user->syncRoles([$data['role']]);
            }
            if ($pairs !== null) {
                $this->assignments->replace($user, $pairs);
            } elseif ($stopsTeaching) {
                $user->teachingAssignments()->delete();
            }
        });

        // A reset password ends every session that was signed in with the old one.
        if (! empty($passwordReset)) {
            $user->tokens()->delete();
        }

        AuditLogger::log('user_updated', $user, [
            'before' => $before,
            'after' => $user->fresh()->only(['name', 'email', 'school_id']),
        ]);

        return response()->json($this->present($user->load(['roles', ...$this->teachingRelations()])), 200);
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorizeManage($user);

        if (auth()->id() === $user->id) {
            return response()->json(['message' => __('Cannot delete your own account.')], 422);
        }

        AuditLogger::log('user_deleted', $user, [
            'before' => $user->only(['name', 'email', 'school_id']),
        ]);

        $user->delete();

        return response()->json(null, 204);
    }

    /**
     * An owner manages only the staff of their own school, and never a superadmin. Without this, destroy() let
     * any owner delete any account by id, and update() matched two users who both had no school (null === null).
     */
    private function authorizeManage(User $user): void
    {
        $actor = auth()->user();
        if ($actor->isSuperAdmin()) {
            return;
        }

        abort_if($user->isSuperAdmin(), 403, __('Forbidden.'));
        abort_unless(
            $actor->school_id !== null && (int) $user->school_id === (int) $actor->school_id && $user->school_id !== null,
            403,
            __('Forbidden.')
        );
    }
}
