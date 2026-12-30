<?php

namespace App\Services\Identity;

use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Identity;
use App\Models\Student;
use App\Services\Exam\ExamScope;
use App\Support\PrivateFiles;

/**
 * What a card says about a person, read live from the student or employee record so nothing is typed twice.
 * Values entered on the identity itself only fill what those records do not hold (or override them).
 */
class IdentityProfile
{
    /** Relations needed by of(); eager load them when building many profiles. */
    public const RELATIONS = [
        'student.enrollments.schoolClass', 'student.enrollments.academicYear', 'student.guardians',
        'employee.user',
    ];

    /** Student records that no longer entitle the holder to a valid card. */
    public const LEFT = ['transferred', 'graduated', 'dropped'];

    public static function of(Identity $identity): array
    {
        $base = match (true) {
            $identity->student_id !== null => self::student($identity->student, $identity->school_id),
            $identity->employee_id !== null => self::employee($identity->employee),
            default => ['full_name' => $identity->full_name, 'number' => $identity->number, 'holder_active' => true],
        };

        return array_merge([
            'full_name' => null, 'number' => null, 'designation' => null, 'unit' => null, 'gender' => null,
            'date_of_birth' => null, 'blood_group' => null, 'emergency_name' => null, 'emergency_phone' => null,
            'academic_year' => null, 'house' => null, 'holder_active' => false,
        ], $base, array_filter([
            'designation' => $identity->designation,
            'unit' => $identity->unit,
            'house' => $identity->house,
            'blood_group' => $identity->blood_group,
            'emergency_name' => $identity->emergency_name,
            'emergency_phone' => $identity->emergency_phone,
        ], 'filled'), ['category' => $identity->category]);
    }

    /** Where the current photograph is: the one uploaded for the card, else the student's. [disk, path] */
    public static function photo(Identity $identity): array
    {
        if ($identity->photo_path) {
            return ['local', $identity->photo_path];
        }

        $path = $identity->student?->photo;

        return [$path ? (PrivateFiles::diskFor($path) ?? PrivateFiles::disk()) : 'local', $path];
    }

    /** The category an employee's job title suggests; the user can change it. */
    public static function suggestCategory(Employee $employee): string
    {
        $title = strtolower($employee->role.' '.$employee->department);

        return match (true) {
            (bool) preg_match('/guard|security|watchman|mlinzi|ulinzi/', $title) => 'security',
            (bool) preg_match('/teach|mwalimu|lecturer|tutor|academic/', $title) => 'teaching',
            (bool) preg_match('/admin|account|bursar|secretary|head|registrar|manager|director|clerk/', $title) => 'administrative',
            default => 'non_teaching',
        };
    }

    /** The pupil's enrollment in this school: the active one, else the latest they had here. */
    private static function enrollmentAt(Student $student, ?int $schoolId): ?Enrollment
    {
        return $student->enrollments
            ->where('school_id', $schoolId)
            ->sortByDesc(fn (Enrollment $e) => [$e->status === 'active', (string) $e->admitted_at, $e->id])
            ->first();
    }

    private static function student(?Student $student, ?int $schoolId): array
    {
        if (! $student) {
            return [];
        }
        $enrollment = self::enrollmentAt($student, $schoolId);
        $guardian = $student->guardians->sortByDesc(fn ($g) => (int) $g->pivot->is_primary)->first();

        return [
            'full_name' => trim(preg_replace('/\s+/', ' ', "{$student->first_name} {$student->middle_name} {$student->last_name}")),
            'number' => $enrollment?->admission_number,
            'designation' => 'Student',
            'unit' => $enrollment?->schoolClass ? ExamScope::classLabel($enrollment->schoolClass) : null,
            'gender' => $student->gender,
            'date_of_birth' => $student->date_of_birth?->toDateString(),
            'blood_group' => $student->blood_group,
            'emergency_name' => $guardian ? trim($guardian->fullName()) : null,
            'emergency_phone' => $guardian?->phone,
            'academic_year' => $enrollment?->academicYear?->name,
            'holder_active' => ! $student->trashed() && $enrollment?->status === 'active'
                && ! in_array((string) ($student->status?->value ?? $student->status), self::LEFT, true),
        ];
    }

    private static function employee(?Employee $employee): array
    {
        if (! $employee) {
            return [];
        }

        return [
            'full_name' => $employee->full_name,
            'number' => $employee->staff_number,
            'designation' => $employee->role,
            'unit' => $employee->department,
            'holder_active' => ! $employee->trashed() && $employee->status !== 'terminated',
        ];
    }
}
