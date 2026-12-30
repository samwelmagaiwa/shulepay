<?php

namespace App\Services\Exam;

use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;

/**
 * What a teacher sees about their own work: the classes and subjects given to them, and
 * how the pupils of one such class are doing in that subject. Nothing outside the
 * assignments, and no fees, contacts or other subjects.
 */
class TeachingService
{
    /** Exams shown side by side; older ones are in the pupil's report cards. */
    private const EXAMS_SHOWN = 6;

    public function __construct(
        private readonly ExamResultsService $results,
        private readonly GradingService $grading,
        private readonly TeacherAssignmentService $assignments,
    ) {}

    public function overview(User $teacher): array
    {
        $rows = TeacherAssignment::with(['schoolClass', 'subject'])->where('user_id', $teacher->id)->get();
        $visible = ExamScope::classes()->whereIn('school_classes.id', $rows->pluck('school_class_id'))->get()->keyBy('id');

        $rosters = $visible->map(fn (SchoolClass $class) => $this->results->enrolled($class)->pluck('student_id'));

        $list = $rows
            ->filter(fn ($row) => $row->subject && $visible->has($row->school_class_id))
            ->sortBy(fn ($row) => sprintf('%06d|%s|%s', $visible[$row->school_class_id]->sort_order, ExamScope::classLabel($visible[$row->school_class_id]), $row->subject->name))
            ->map(fn ($row) => [
                'school_class_id' => $row->school_class_id,
                'subject_id' => $row->subject_id,
                'class' => ExamScope::classLabel($visible[$row->school_class_id]),
                'subject' => $row->subject->name,
                'students' => $rosters[$row->school_class_id]->count(),
            ])
            ->values();

        return [
            'assignments' => $list->all(),
            'totals' => [
                'classes' => $list->pluck('school_class_id')->unique()->count(),
                'subjects' => $list->pluck('subject_id')->unique()->count(),
                'students' => $rosters->flatten()->unique()->count(),
            ],
        ];
    }

    /** @throws ExamException when the class and subject are not this teacher's */
    public function roster(User $teacher, SchoolClass $class, Subject $subject): array
    {
        // Strict for everyone who calls it, not only the restricted roles.
        $assigned = TeacherAssignment::where('user_id', $teacher->id)
            ->where('school_class_id', $class->id)
            ->where('subject_id', $subject->id)
            ->exists();
        if (! $assigned) {
            throw ExamException::forbidden(
                __('exams.err.teacher_not_assigned', ['subject' => $subject->name, 'class' => ExamScope::classLabel($class)]),
                'TEACHER_NOT_ASSIGNED',
            );
        }

        $exams = Exam::query()
            ->whereIn('status', ['open', 'published'])
            ->latest('id')
            ->get()
            ->filter(fn (Exam $exam) => $exam->coversClass($class))
            ->take(self::EXAMS_SHOWN)
            ->reverse()
            ->values();

        $enrolled = $this->results->enrolled($class);
        $stored = ExamResult::query()
            ->whereIn('exam_id', $exams->pluck('id'))
            ->where('subject_id', $subject->id)
            ->whereIn('student_id', $enrolled->pluck('student_id'))
            ->get()
            ->keyBy(fn (ExamResult $r) => "{$r->student_id}-{$r->exam_id}");
        $graders = $exams->mapWithKeys(fn (Exam $exam) => [$exam->id => $this->grading->forExam($exam)]);

        $students = $enrolled->map(function ($enrollment) use ($exams, $stored, $graders) {
            $marks = [];
            $percents = [];
            foreach ($exams as $exam) {
                $result = $stored->get("{$enrollment->student_id}-{$exam->id}");
                $percent = $this->results->percent($exam, $result?->marks);
                if ($percent !== null) {
                    $percents[] = $percent;
                }
                $marks[$exam->id] = [
                    'marks' => $result?->marks,
                    'absent' => (bool) $result?->is_absent,
                    'grade' => $graders[$exam->id]->gradeFor($percent)?->grade,
                ];
            }
            $average = $percents ? round(array_sum($percents) / count($percents), 1) : null;

            return [
                'student_id' => $enrollment->student_id,
                'full_name' => ExamScope::personName($enrollment->student),
                'admission_number' => $enrollment->admission_number,
                'gender' => $enrollment->student->gender,
                'marks' => (object) $marks,
                'average' => $average,
                'grade' => $this->grading->gradeFor($average)?->grade,
            ];
        })->values();

        $averages = $students->pluck('average')->filter(fn ($a) => $a !== null);

        return [
            'class' => ['id' => $class->id, 'label' => ExamScope::classLabel($class)],
            'subject' => ['id' => $subject->id, 'name' => $subject->name],
            'restricted' => $this->assignments->isRestricted($teacher),
            'exams' => $exams->map(fn (Exam $exam) => [
                'id' => $exam->id,
                'name' => $exam->name,
                'status' => $exam->status,
                'out_of' => (int) ($exam->out_of ?? 100),
            ])->all(),
            'students' => $students->all(),
            'average' => $averages->isEmpty() ? null : round($averages->avg(), 1),
        ];
    }
}
