<?php

namespace App\Services\Exam;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which subject a teacher teaches in which class. Classroom teachers may only
 * enter marks for their own assignments; coordinators and heads can be given
 * subjects too but may, like the owner, enter marks for anything.
 */
class TeacherAssignmentService
{
    /** Roles whose marks entry is limited to their assignments. */
    public static function restrictedRoles(): array
    {
        return UserRole::classroomRoles();
    }

    public function isRestricted(User $user): bool
    {
        return in_array($user->userRole()?->value, self::restrictedRoles(), true);
    }

    /** @throws ExamException when a classroom teacher enters marks outside their assignments */
    public function assertMayEnter(User $user, SchoolClass $class, Subject $subject): void
    {
        if (! $this->isRestricted($user)) {
            return;
        }

        $assigned = TeacherAssignment::query()
            ->where('user_id', $user->id)
            ->where('school_class_id', $class->id)
            ->where('subject_id', $subject->id)
            ->exists();

        if (! $assigned) {
            throw ExamException::forbidden(
                __('exams.err.teacher_not_assigned', ['subject' => $subject->name, 'class' => ExamScope::classLabel($class)]),
                'TEACHER_NOT_ASSIGNED',
            );
        }
    }

    /**
     * What this user may enter marks for. Unrestricted users get `restricted: false`
     * and the UI offers every class and subject.
     *
     * @return array{restricted: bool, assignments: array<int, array{school_class_id: int, subject_id: int}>}
     */
    public function forUser(User $user): array
    {
        $restricted = $this->isRestricted($user);

        return [
            'restricted' => $restricted,
            'assignments' => $restricted
                ? TeacherAssignment::where('user_id', $user->id)
                    ->get(['school_class_id', 'subject_id'])
                    ->map(fn ($a) => ['school_class_id' => $a->school_class_id, 'subject_id' => $a->subject_id])
                    ->all()
                : [],
        ];
    }

    /** Everyone of the school who can be given subjects, with their assignments. */
    public function teachers(): Collection
    {
        return ExamScope::whereSchool(User::query(), 'users.school_id')
            ->whereHas('roles', fn ($q) => $q->whereIn('name', UserRole::assignableRoles()))
            ->with('roles')
            ->orderBy('name')
            ->get(['users.id', 'users.name'])
            ->map(fn (User $teacher) => [
                'id' => $teacher->id,
                'name' => $teacher->name,
                'role' => $teacher->userRole()?->value,
                'assignments' => TeacherAssignment::where('user_id', $teacher->id)
                    ->get(['school_class_id', 'subject_id'])
                    ->map(fn ($a) => ['school_class_id' => $a->school_class_id, 'subject_id' => $a->subject_id])
                    ->all(),
            ]);
    }

    /**
     * Replace a teacher's assignments. Every pair must be a subject the class
     * actually sits, in a class of the teacher's own school.
     *
     * @param  array<int, array{school_class_id: int, subject_id: int}>  $pairs
     */
    public function sync(User $teacher, array $pairs): int
    {
        if (! in_array($teacher->userRole()?->value, UserRole::assignableRoles(), true)) {
            throw ExamException::invalid(__('exams.err.not_a_teacher'), 'NOT_A_TEACHER');
        }

        $classes = ExamScope::classes();
        if ($schoolIds = $teacher->allAccessibleSchoolIds()) {
            $classes->whereIn('school_classes.school_id', $schoolIds);
        }

        return $this->replace($teacher, $this->validPairs($pairs, $classes));
    }

    /** Is there anything a teacher of this school could be given? Without subjects, nothing. */
    public function hasAssignableSubjects(int $schoolId): bool
    {
        return SchoolClass::query()
            ->where('school_id', $schoolId)
            ->whereHas('subjects', fn ($q) => $q->withoutGlobalScope('school'))
            ->exists();
    }

    /**
     * @param  array<int, array{school_class_id: int, subject_id: int}>  $pairs
     * @param  Builder<SchoolClass>  $classes  the classes this person may be given
     * @return Collection<int, array{0: int, 1: int}> class and subject ids, without repeats
     *
     * @throws ExamException when a pair is not a subject taught in one of those classes
     */
    public function validPairs(array $pairs, Builder $classes): Collection
    {
        $pairs = collect($pairs)->map(fn ($p) => [(int) $p['school_class_id'], (int) $p['subject_id']])->unique(fn ($p) => implode('-', $p))->values();

        $invalid = [];
        foreach ($pairs->groupBy(0) as $classId => $group) {
            $class = (clone $classes)->find($classId);
            // The class decides the school; the school picked in the header must not hide its subjects.
            $taught = $class?->subjects()->withoutGlobalScope('school')->pluck('subjects.id') ?? collect();

            foreach ($group as [, $subjectId]) {
                if (! $class || ! $taught->contains($subjectId)) {
                    $invalid[] = ['school_class_id' => $classId, 'subject_id' => $subjectId];
                }
            }
        }

        if ($invalid) {
            throw ExamException::invalid(
                __('exams.err.subjects_not_in_classes'),
                'SUBJECT_NOT_IN_CLASS',
                ['pairs' => $invalid],
            );
        }

        return $pairs;
    }

    /** @param  Collection<int, array{0: int, 1: int}>  $pairs  from validPairs() */
    public function replace(User $teacher, Collection $pairs): int
    {
        DB::transaction(function () use ($teacher, $pairs) {
            TeacherAssignment::where('user_id', $teacher->id)->delete();
            $pairs->each(fn ($p) => TeacherAssignment::create([
                'user_id' => $teacher->id, 'school_class_id' => $p[0], 'subject_id' => $p[1],
            ]));
        });

        return $pairs->count();
    }
}
