<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The plain "teacher" role: registered with the classes and subjects they teach (changeable
 * later), sees and marks only those, and reaches nothing else in either school.
 */
class TeacherRoleTest extends TestCase
{
    use RefreshDatabase;

    private School $primary;

    private School $secondary;

    private SchoolClass $class;

    private SchoolClass $otherClass;

    private SchoolClass $formOne;

    private Subject $math;

    private Subject $english;

    private Subject $physics;

    private Term $term;

    private Student $pupil;

    private User $owner;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        foreach (['superadmin', 'owner', 'accountant', 'head_teacher', 'headmaster', 'academic_pri', 'academic_sec', 'teacher_pri', 'teacher_sec', 'teacher', 'parent'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->primary = School::create(['name' => 'Alpha', 'code' => 'ALP', 'slug' => 'alpha', 'level' => 'primary', 'is_active' => true]);
        $this->secondary = School::create(['name' => 'Sigma', 'code' => 'SIG', 'slug' => 'sigma', 'level' => 'secondary', 'is_active' => true]);
        $year = AcademicYear::create(['school_id' => $this->primary->id, 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => 'Term 1', 'number' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-04-30', 'is_current' => true]);

        $this->class = SchoolClass::create(['school_id' => $this->primary->id, 'name' => 'Darasa la 5', 'sort_order' => 1]);
        $this->otherClass = SchoolClass::create(['school_id' => $this->primary->id, 'name' => 'Darasa la 6', 'sort_order' => 2]);
        $this->formOne = SchoolClass::create(['school_id' => $this->secondary->id, 'name' => 'Form One', 'sort_order' => 1]);

        $this->math = Subject::create(['school_id' => $this->primary->id, 'name' => 'Hisabati', 'code' => 'MATH', 'is_active' => true]);
        $this->english = Subject::create(['school_id' => $this->primary->id, 'name' => 'Kiingereza', 'code' => 'ENG', 'is_active' => true]);
        $this->physics = Subject::create(['school_id' => $this->secondary->id, 'name' => 'Physics', 'code' => 'PHY', 'is_active' => true]);
        $this->class->subjects()->sync([$this->math->id, $this->english->id]);
        $this->otherClass->subjects()->sync([$this->math->id]);
        $this->formOne->subjects()->sync([$this->physics->id]);

        $this->pupil = Student::create(['first_name' => 'Ali', 'last_name' => 'Juma', 'status' => 'active']);
        Enrollment::create(['student_id' => $this->pupil->id, 'school_id' => $this->primary->id, 'school_class_id' => $this->class->id, 'academic_year_id' => $year->id, 'admission_number' => 'ALP/1', 'status' => 'active', 'admitted_at' => now()]);

        $this->owner = $this->staff('owner');
        $this->superadmin = $this->staff('superadmin');
    }

    private function staff(string $role, ?School $school = null): User
    {
        $user = User::factory()->create(['school_id' => ($school ?? $this->primary)->id]);
        $user->assignRole($role);

        return $user;
    }

    private function as(User $user, ?School $school = null): static
    {
        $this->app['auth']->forgetGuards();
        app()->forgetInstance('active_school');

        $this->flushHeaders()->withToken($user->createToken('t')->plainTextToken);

        return $school ? $this->withHeader('X-School-Id', (string) $school->id) : $this;
    }

    private function pair(SchoolClass $class, Subject $subject): array
    {
        return ['school_class_id' => $class->id, 'subject_id' => $subject->id];
    }

    private function form(array $extra = []): array
    {
        return $extra + ['name' => 'Neema Teacher', 'email' => 'neema@alpha.test', 'phone' => '0712000111', 'role' => 'teacher'];
    }

    private function assigned(User $user): array
    {
        return TeacherAssignment::where('user_id', $user->id)->orderBy('school_class_id')->orderBy('subject_id')
            ->get()->map(fn ($a) => [$a->school_class_id, $a->subject_id])->all();
    }

    private function teacherOf(array $pairs, ?School $school = null): User
    {
        $teacher = $this->staff('teacher', $school);
        foreach ($pairs as $pair) {
            TeacherAssignment::create(['user_id' => $teacher->id] + $pair);
        }

        return $teacher;
    }

    public function test_the_owner_registers_a_teacher_with_classes_and_subjects(): void
    {
        $response = $this->as($this->owner)->postJson('/api/users', $this->form(['assignments' => [
            $this->pair($this->class, $this->math), $this->pair($this->otherClass, $this->math),
        ]]))->assertCreated()
            ->assertJsonPath('school_id', $this->primary->id)
            ->assertJsonCount(2, 'teaching')
            ->assertJsonPath('teaching.0.subject', 'Hisabati');

        $teacher = User::findOrFail($response->json('id'));
        $this->assertSame(['teacher'], $teacher->getRoleNames()->all());
        $this->assertTrue((bool) $teacher->must_change_password);
        $this->assertArrayNotHasKey('password', $response->json());

        $this->as($this->owner)->getJson('/api/users')->assertOk()->assertJsonFragment(['subject' => 'Hisabati', 'class' => 'Darasa la 5']);
    }

    public function test_a_teacher_needs_at_least_one_class_and_subject_of_their_own_school(): void
    {
        foreach ([
            [],
            [$this->pair($this->class, $this->physics)],        // subject the class does not take
            [$this->pair($this->formOne, $this->physics)],      // another school's class
            [$this->pair($this->otherClass, $this->english)],   // not taught in that class
        ] as $assignments) {
            $this->as($this->owner)->postJson('/api/users', $this->form(['assignments' => $assignments]))->assertStatus(422);
        }
        $this->assertDatabaseMissing('users', ['email' => 'neema@alpha.test']);
    }

    public function test_a_school_without_subjects_can_still_register_teachers(): void
    {
        $this->formOne->subjects()->sync([]);

        $this->as($this->superadmin)->postJson('/api/users', $this->form(['school_id' => $this->secondary->id]))
            ->assertCreated()->assertJsonPath('teaching', []);
    }

    public function test_the_superadmin_registers_a_teacher_in_the_school_chosen_on_the_form(): void
    {
        // Viewing the primary school, but choosing the secondary one on the form.
        $response = $this->as($this->superadmin, $this->primary)->postJson('/api/users', $this->form([
            'school_id' => $this->secondary->id,
            'assignments' => [$this->pair($this->formOne, $this->physics)],
        ]))->assertCreated()
            ->assertJsonPath('school_id', $this->secondary->id)
            ->assertJsonPath('teaching.0.subject', 'Physics');

        $this->assertSame([[$this->formOne->id, $this->physics->id]], $this->assigned(User::findOrFail($response->json('id'))));
    }

    public function test_an_owner_cannot_place_staff_in_another_school(): void
    {
        $this->as($this->owner)->postJson('/api/users', $this->form([
            'school_id' => $this->secondary->id,
            'assignments' => [$this->pair($this->class, $this->math)],
        ]))->assertCreated()->assertJsonPath('school_id', $this->primary->id);

        $this->as($this->owner)->getJson('/api/users/teaching-options?school_id='.$this->secondary->id)
            ->assertForbidden();
    }

    public function test_the_staff_form_is_offered_the_classes_of_the_chosen_school(): void
    {
        $this->as($this->superadmin, $this->primary)->getJson('/api/users/teaching-options?school_id='.$this->secondary->id)
            ->assertOk()
            ->assertJsonCount(1, 'classes')
            ->assertJsonPath('classes.0.label', 'Form One')
            ->assertJsonPath('classes.0.subject_ids', [$this->physics->id])
            ->assertJsonPath('subjects.0.name', 'Physics');

        $this->as($this->staff('accountant'))->getJson('/api/users/teaching-options')->assertForbidden();
    }

    public function test_classes_and_subjects_can_be_changed_later(): void
    {
        $teacher = $this->teacherOf([$this->pair($this->class, $this->math)]);

        $this->as($this->owner)->putJson("/api/users/{$teacher->id}", [
            'name' => $teacher->name, 'role' => 'teacher',
            'assignments' => [$this->pair($this->class, $this->english), $this->pair($this->otherClass, $this->math)],
        ])->assertOk()->assertJsonCount(2, 'teaching');
        $this->assertSame([[$this->class->id, $this->english->id], [$this->otherClass->id, $this->math->id]], $this->assigned($teacher));

        // Editing something else leaves the classes alone.
        $this->as($this->owner)->putJson("/api/users/{$teacher->id}", ['name' => 'New Name'])->assertOk();
        $this->assertCount(2, $this->assigned($teacher));

        // A bad change is refused whole: nothing is renamed or removed.
        $this->as($this->owner)->putJson("/api/users/{$teacher->id}", ['name' => 'Changed', 'assignments' => []])->assertStatus(422);
        $this->assertSame('New Name', $teacher->fresh()->name);
        $this->assertCount(2, $this->assigned($teacher));

        // Somebody who stops teaching keeps no classes.
        $this->as($this->owner)->putJson("/api/users/{$teacher->id}", ['role' => 'accountant'])->assertOk();
        $this->assertSame([], $this->assigned($teacher));
    }

    public function test_the_teacher_sees_their_own_classes_and_only_their_subject(): void
    {
        $teacher = $this->teacherOf([$this->pair($this->class, $this->math)]);

        $this->as($teacher)->getJson('/api/my-teaching')
            ->assertOk()
            ->assertJsonCount(1, 'data.assignments')
            ->assertJsonPath('data.totals', ['classes' => 1, 'subjects' => 1, 'students' => 1]);

        $roster = "/api/my-teaching/students?school_class_id={$this->class->id}&subject_id=";
        $this->as($teacher)->getJson($roster.$this->math->id)
            ->assertOk()->assertJsonPath('data.students.0.full_name', 'Ali Juma');
        $this->assertSame(
            ['student_id', 'full_name', 'admission_number', 'gender', 'marks', 'average', 'grade'],
            array_keys($this->as($teacher)->getJson($roster.$this->math->id)->json('data.students.0')),
        );
        $this->as($teacher)->getJson($roster.$this->english->id)->assertForbidden();
        $this->as($teacher)->getJson("/api/my-teaching/students?school_class_id={$this->formOne->id}&subject_id={$this->physics->id}")->assertNotFound();
        $this->as($teacher, $this->secondary)->getJson('/api/my-teaching')->assertForbidden();
    }

    public function test_the_teacher_enters_marks_for_their_own_subject_only(): void
    {
        $head = $this->staff('head_teacher');
        $teacher = $this->teacherOf([$this->pair($this->class, $this->math)]);
        $exam = $this->as($head)->postJson('/api/exams', [
            'name' => 'Terminal 1', 'type' => 'terminal', 'term_id' => $this->term->id, 'all_classes' => true, 'out_of' => 100, 'require_comments' => false,
        ])->assertSuccessful()->json('data.id');
        $this->as($head)->postJson("/api/exams/{$exam}/open")->assertOk();

        $entries = [['student_id' => $this->pupil->id, 'marks' => 71]];
        $own = $this->pair($this->class, $this->math);
        $foreign = $this->pair($this->class, $this->english);

        $this->as($teacher)->getJson('/api/exams')->assertOk()->assertJsonFragment(['id' => $exam]);
        $this->as($teacher)->getJson('/api/exams/my-assignments')->assertOk()->assertJsonPath('data.restricted', true);
        $this->as($teacher)->putJson("/api/exams/{$exam}/marks", $own + ['entries' => $entries])->assertOk();
        $this->as($teacher)->getJson("/api/exams/{$exam}/marks?".http_build_query($foreign))->assertForbidden();
        $this->as($teacher)->putJson("/api/exams/{$exam}/marks", $foreign + ['entries' => $entries])->assertForbidden();
        $this->as($teacher)->postJson("/api/exams/{$exam}/marks/submit", $foreign)->assertForbidden();
        $this->assertSame([$this->math->id], Exam::findOrFail($exam)->results()->pluck('subject_id')->all());
    }

    /** Every API route there is: whatever is not listed here must be closed to a plain teacher. */
    public function test_nothing_outside_their_teaching_is_open_to_them(): void
    {
        $teacher = $this->teacherOf([$this->pair($this->class, $this->math)]);
        $exam = Exam::create(['school_id' => $this->primary->id, 'term_id' => $this->term->id, 'academic_year_id' => $this->term->academic_year_id, 'name' => 'T1', 'type' => 'test', 'status' => 'published', 'all_classes' => true, 'out_of' => 100]);

        // Open to everyone signed in (parents included), or part of a teacher's own work.
        $allowed = '#^api/(auth/|2fa/|settings/|locations/|branding$|session-settings$|files/|schools(/\{school\})?$|school-classes(/\{school_class\})?$|academic-years(/\{academic_year\})?$|terms(/\{term\})?$|subjects$|grading-scale$|class-subjects$|exams$|exams/\{exam\}$|exams/my-assignments$|exams/\{exam\}/marks(/submit|/template|/import)?$|my-teaching|notifications|my-payroll)#';
        $ids = ['{student}' => $this->pupil->id, '{exam}' => $exam->id, '{user}' => $this->owner->id, '{school}' => $this->primary->id, '{class}' => $this->class->id];

        // The sweep is about authorisation, not rate limits.
        $this->withoutMiddleware(ThrottleRequests::class);

        $open = [];
        $refused = 0;
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/') || preg_match($allowed, $uri)) {
                continue;
            }
            $method = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']))[0];
            $url = '/'.preg_replace('/\{[^}]+\}/', '1', strtr($uri, $ids));
            $status = $this->as($teacher)->json($method, $url)->getStatusCode();
            if (in_array($status, [403, 404], true)) {
                $refused++;
            } else {
                $open[] = "{$method} {$uri} -> {$status}";
            }
        }

        $this->assertSame([], $open);
        $this->assertGreaterThan(150, $refused);
        $this->assertSame(1, TeacherAssignment::where('user_id', $teacher->id)->count());
    }

    public function test_heads_and_coordinators_can_be_registered_with_or_without_subjects(): void
    {
        foreach (['academic_pri' => 'coordinator', 'head_teacher' => 'head'] as $role => $name) {
            $this->as($this->owner)->postJson('/api/users', $this->form([
                'role' => $role, 'email' => "{$name}@alpha.test", 'assignments' => [$this->pair($this->class, $this->math)],
            ]))->assertCreated()->assertJsonPath('teaching.0.subject', 'Hisabati');

            $this->as($this->owner)->postJson('/api/users', $this->form([
                'role' => $role, 'email' => "{$name}2@alpha.test",
            ]))->assertCreated()->assertJsonPath('teaching', []);
        }

        // What they are given is still checked like anybody's.
        $this->as($this->owner)->postJson('/api/users', $this->form([
            'role' => 'academic_pri', 'email' => 'x@alpha.test', 'assignments' => [$this->pair($this->formOne, $this->physics)],
        ]))->assertStatus(422);
    }

    public function test_subjects_can_be_taken_away_from_a_coordinator_again(): void
    {
        $coordinator = $this->staff('academic_pri');
        TeacherAssignment::create(['user_id' => $coordinator->id] + $this->pair($this->class, $this->math));

        $this->as($this->owner)->putJson("/api/users/{$coordinator->id}", ['name' => 'Renamed'])->assertOk();
        $this->assertCount(1, $this->assigned($coordinator));

        $this->as($this->owner)->putJson("/api/users/{$coordinator->id}", ['assignments' => []])->assertOk()->assertJsonPath('teaching', []);
        $this->assertSame([], $this->assigned($coordinator));
    }

    public function test_the_teachers_screen_gives_and_takes_subjects_for_everyone_who_teaches(): void
    {
        $coordinator = $this->staff('academic_pri');
        $head = $this->staff('head_teacher');
        $accountant = $this->staff('accountant');

        $listed = collect($this->as($coordinator)->getJson('/api/teacher-assignments')->assertOk()->json('data'));
        $this->assertEqualsCanonicalizing([$coordinator->id, $head->id], $listed->pluck('id')->all());
        $this->assertSame('head_teacher', $listed->firstWhere('id', $head->id)['role']);

        $this->as($coordinator)->putJson("/api/teacher-assignments/{$head->id}", ['assignments' => [$this->pair($this->class, $this->english)]])->assertOk();
        $this->assertSame([[$this->class->id, $this->english->id]], $this->assigned($head));
        $this->as($coordinator)->putJson("/api/teacher-assignments/{$head->id}", ['assignments' => [$this->pair($this->formOne, $this->physics)]])->assertStatus(422);
        $this->as($coordinator)->putJson("/api/teacher-assignments/{$head->id}", ['assignments' => []])->assertOk();
        $this->assertSame([], $this->assigned($head));

        // People who do not teach are not given subjects.
        foreach ([$accountant, $this->owner] as $other) {
            $this->as($coordinator)->putJson("/api/teacher-assignments/{$other->id}", ['assignments' => [$this->pair($this->class, $this->math)]])->assertStatus(422);
        }
        $this->as($accountant)->putJson("/api/teacher-assignments/{$head->id}", ['assignments' => []])->assertForbidden();
    }

    public function test_subjects_do_not_narrow_what_a_head_or_coordinator_may_do(): void
    {
        foreach (['head_teacher', 'academic_pri'] as $role) {
            $user = $this->staff($role);
            TeacherAssignment::create(['user_id' => $user->id] + $this->pair($this->class, $this->math));

            $this->as($user)->getJson('/api/exams/my-assignments')->assertOk()->assertJsonPath('data.restricted', false);
            $this->as($user)->getJson('/api/my-teaching')->assertOk()
                ->assertJsonCount(1, 'data.assignments')
                ->assertJsonPath('data.assignments.0.subject', 'Hisabati');
            // "My classes" is only ever about what they were given.
            $this->as($user)->getJson("/api/my-teaching/students?school_class_id={$this->class->id}&subject_id={$this->english->id}")->assertForbidden();
        }

        $head = User::role('head_teacher')->firstOrFail();
        $exam = $this->as($head)->postJson('/api/exams', [
            'name' => 'Terminal 1', 'type' => 'terminal', 'term_id' => $this->term->id, 'all_classes' => true, 'out_of' => 100, 'require_comments' => false,
        ])->assertSuccessful()->json('data.id');
        $this->as($head)->postJson("/api/exams/{$exam}/open")->assertOk();
        $this->as($head)->putJson("/api/exams/{$exam}/marks", $this->pair($this->class, $this->english) + [
            'entries' => [['student_id' => $this->pupil->id, 'marks' => 64]],
        ])->assertOk();
    }

    public function test_classes_stay_or_go_with_the_new_role(): void
    {
        $teacher = $this->teacherOf([$this->pair($this->class, $this->math)]);

        $this->as($this->owner)->putJson("/api/users/{$teacher->id}", ['role' => 'academic_pri'])->assertOk()->assertJsonCount(1, 'teaching');
        $this->assertCount(1, $this->assigned($teacher));

        $this->as($this->owner)->putJson("/api/users/{$teacher->id}", ['role' => 'accountant'])->assertOk();
        $this->assertSame([], $this->assigned($teacher));
    }

    public function test_the_setup_guide_counts_only_classroom_teachers(): void
    {
        $head = $this->staff('head_teacher');
        TeacherAssignment::create(['user_id' => $head->id] + $this->pair($this->class, $this->math));
        $this->teacherOf([]);

        $step = collect($this->as($head)->getJson('/api/exams/readiness')->assertOk()->json('data.steps'))->firstWhere('key', 'teachers');
        $this->assertSame([false, 0, 1], [$step['done'], $step['count'], $step['total']]);
    }

    public function test_the_migration_adds_only_the_teacher_role(): void
    {
        Role::where('name', 'teacher')->delete();
        $before = Role::orderBy('id')->pluck('name')->all();

        (require database_path('migrations/2026_12_31_200000_add_teacher_role.php'))->up();

        $this->assertSame([...$before, 'teacher'], Role::orderBy('id')->pluck('name')->all());
    }
}
