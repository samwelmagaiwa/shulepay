<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\ExpenseCategory;
use App\Models\FeeStructure;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentDraft;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * A user of school A must never read or change school B's records by naming their ids. Each test here is one
 * endpoint that used to allow it.
 */
class CrossSchoolSecurityTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private SchoolClass $classA;

    private SchoolClass $classB;

    private AcademicYear $yearB;

    private Term $termB;

    private Student $studentA;

    private Student $studentB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['superadmin', 'owner', 'accountant', 'teacher_pri'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->schoolA = School::create(['name' => 'Alpha', 'code' => 'ALP', 'slug' => 'alpha', 'level' => 'primary', 'is_active' => true]);
        $this->schoolB = School::create(['name' => 'Beta', 'code' => 'BET', 'slug' => 'beta', 'level' => 'primary', 'is_active' => true]);

        $yearA = AcademicYear::create(['school_id' => $this->schoolA->id, 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
        $this->yearB = AcademicYear::create(['school_id' => $this->schoolB->id, 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
        $this->termB = Term::create(['academic_year_id' => $this->yearB->id, 'name' => 'Muhula 1', 'number' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-04-30', 'is_current' => true]);

        $this->classA = SchoolClass::create(['school_id' => $this->schoolA->id, 'name' => 'Darasa la 1', 'sort_order' => 1]);
        $this->classB = SchoolClass::create(['school_id' => $this->schoolB->id, 'name' => 'Darasa la 1', 'sort_order' => 1]);

        $this->studentA = Student::create(['first_name' => 'Juma', 'last_name' => 'Alpha', 'status' => 'active']);
        Enrollment::create(['student_id' => $this->studentA->id, 'school_id' => $this->schoolA->id, 'school_class_id' => $this->classA->id, 'academic_year_id' => $yearA->id, 'admission_number' => 'ALP-1', 'status' => 'active', 'admitted_at' => '2026-01-10']);

        $this->studentB = Student::create(['first_name' => 'Ali', 'last_name' => 'Beta', 'status' => 'active']);
        Enrollment::create(['student_id' => $this->studentB->id, 'school_id' => $this->schoolB->id, 'school_class_id' => $this->classB->id, 'academic_year_id' => $this->yearB->id, 'admission_number' => 'BET-1', 'status' => 'active', 'admitted_at' => '2026-01-10']);
    }

    private function user(string $role, ?School $school, array $attrs = []): User
    {
        $u = User::factory()->create(['school_id' => $school?->id, 'password' => 'Secret123'] + $attrs);
        $u->assignRole($role);

        return $u;
    }

    private function as(User $u): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$u->createToken('t')->plainTextToken];
    }

    // ── Schools ────────────────────────────────────────────────

    public function test_an_owner_cannot_switch_off_or_delete_another_school(): void
    {
        $h = $this->as($this->user('owner', $this->schoolA));

        $this->patchJson("/api/schools/{$this->schoolB->id}/toggle-status", [], $h)->assertForbidden();
        $this->deleteJson("/api/schools/{$this->schoolB->id}", [], $h)->assertForbidden();

        $this->assertTrue($this->schoolB->fresh()->is_active);
    }

    public function test_an_owner_can_still_switch_off_their_own_school(): void
    {
        $h = $this->as($this->user('owner', $this->schoolA));

        $this->patchJson("/api/schools/{$this->schoolA->id}/toggle-status", [], $h)->assertOk();
        $this->assertFalse($this->schoolA->fresh()->is_active);
    }

    // ── Users and school access ────────────────────────────────

    public function test_an_owner_cannot_delete_or_edit_staff_of_another_school_or_a_superadmin(): void
    {
        $h = $this->as($this->user('owner', $this->schoolA));
        $staffB = $this->user('accountant', $this->schoolB);
        $super = $this->user('superadmin', $this->schoolA);

        $this->deleteJson("/api/users/{$staffB->id}", [], $h)->assertForbidden();
        $this->deleteJson("/api/users/{$super->id}", [], $h)->assertForbidden();
        $this->putJson("/api/users/{$super->id}", ['password' => 'Takeover123'], $h)->assertForbidden();

        $this->assertNotNull($staffB->fresh());
        $this->assertNotNull($super->fresh());
    }

    public function test_two_users_without_a_school_are_not_the_same_school(): void
    {
        $h = $this->as($this->user('owner', null));
        $loose = $this->user('accountant', null);

        $this->putJson("/api/users/{$loose->id}", ['name' => 'Changed'], $h)->assertForbidden();
    }

    public function test_an_owner_can_still_manage_their_own_staff_and_a_reset_signs_them_out(): void
    {
        $h = $this->as($this->user('owner', $this->schoolA));
        $staffA = $this->user('accountant', $this->schoolA);
        $staffA->createToken('phone');

        $this->putJson("/api/users/{$staffA->id}", ['password' => 'Newpass123'], $h)->assertOk();
        $this->assertSame(0, $staffA->tokens()->count());

        $this->deleteJson("/api/users/{$staffA->id}", [], $h)->assertNoContent();
    }

    public function test_an_owner_cannot_change_school_access_of_another_schools_staff(): void
    {
        $h = $this->as($this->user('owner', $this->schoolA));
        $staffB = $this->user('accountant', $this->schoolB);

        $this->getJson("/api/user-school-access/{$staffB->id}", $h)->assertForbidden();
        $this->postJson('/api/user-school-access', ['user_id' => $staffB->id, 'school_id' => $this->schoolA->id], $h)->assertForbidden();
        $this->deleteJson("/api/user-school-access/{$staffB->id}/{$this->schoolB->id}", [], $h)->assertForbidden();
    }

    // ── Fee structures ─────────────────────────────────────────

    public function test_fee_structures_of_another_school_are_out_of_reach(): void
    {
        $structureB = FeeStructure::create([
            'school_id' => $this->schoolB->id, 'school_class_id' => $this->classB->id,
            'academic_year_id' => $this->yearB->id, 'term_id' => $this->termB->id, 'name' => 'Ada B', 'fee_mode' => 'per_term',
        ]);
        $h = $this->as($this->user('accountant', $this->schoolA));

        $this->getJson("/api/fee-structures/{$structureB->id}", $h)->assertForbidden();
        $this->putJson("/api/fee-structures/{$structureB->id}", ['items' => [['name' => 'X', 'amount_cents' => 1]]], $h)->assertForbidden();
        $this->deleteJson("/api/fee-structures/{$structureB->id}", [], $h)->assertForbidden();
        $this->assertNotContains($structureB->id, collect($this->getJson('/api/fee-structures', $h)->json())->pluck('id'));

        $this->postJson('/api/fee-structures', [
            'school_id' => $this->schoolB->id, 'school_class_id' => $this->classB->id,
            'academic_year_id' => $this->yearB->id, 'term_id' => $this->termB->id,
            'items' => [['name' => 'Ada', 'amount_cents' => 1000]],
        ], $h)->assertForbidden();

        $this->assertDatabaseHas('fee_structures', ['id' => $structureB->id]);
    }

    // ── Expense categories ─────────────────────────────────────

    public function test_expense_categories_of_another_school_and_shared_ones_are_protected(): void
    {
        $catB = ExpenseCategory::create(['school_id' => $this->schoolB->id, 'name' => 'Umeme', 'type' => 'operational']);
        $shared = ExpenseCategory::create(['school_id' => null, 'name' => 'Maji', 'type' => 'operational']);
        $h = $this->as($this->user('accountant', $this->schoolA));

        $this->putJson("/api/expense-categories/{$catB->id}", ['name' => 'Hacked'], $h)->assertForbidden();
        $this->deleteJson("/api/expense-categories/{$catB->id}", [], $h)->assertForbidden();
        $this->putJson("/api/expense-categories/{$shared->id}", ['name' => 'Hacked'], $h)->assertForbidden();

        $hOwner = $this->as($this->user('owner', $this->schoolA));
        $this->putJson("/api/expense-categories/{$shared->id}", ['name' => 'Maji safi'], $hOwner)->assertOk();
    }

    // ── Attendance ─────────────────────────────────────────────

    public function test_a_teacher_cannot_read_or_mark_another_schools_register(): void
    {
        $h = $this->as($this->user('teacher_pri', $this->schoolA));

        $this->getJson("/api/attendance/register?school_class_id={$this->classB->id}", $h)->assertForbidden();
        $this->postJson('/api/attendance/bulk-mark', [
            'school_class_id' => $this->classB->id, 'date' => '2026-02-02',
            'records' => [['student_id' => $this->studentB->id, 'status' => 'absent']],
        ], $h)->assertForbidden();
        $this->getJson("/api/attendance/student-report?student_id={$this->studentB->id}&from_date=2026-01-01&to_date=2026-12-31", $h)
            ->assertForbidden();

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_a_pupil_from_elsewhere_cannot_be_put_on_a_register(): void
    {
        $h = $this->as($this->user('teacher_pri', $this->schoolA));

        $this->postJson('/api/attendance/bulk-mark', [
            'school_class_id' => $this->classA->id, 'date' => '2026-02-02',
            'records' => [['student_id' => $this->studentB->id, 'status' => 'absent']],
        ], $h)->assertUnprocessable();

        $this->getJson("/api/attendance/register?school_class_id={$this->classA->id}", $h)->assertOk();
        $this->getJson("/api/attendance/student-report?student_id={$this->studentA->id}&from_date=2026-01-01&to_date=2026-12-31", $h)
            ->assertOk();
    }

    // ── Account settings ───────────────────────────────────────

    public function test_turning_2fa_off_needs_the_password(): void
    {
        $u = $this->user('accountant', $this->schoolA, ['2fa_enabled' => true, 'phone' => '0712345678']);
        $h = $this->as($u);

        $this->postJson('/api/settings/toggle-2fa', [], $h)->assertUnprocessable();
        $this->postJson('/api/settings/toggle-2fa', ['current_password' => 'wrong'], $h)->assertUnprocessable();
        $this->assertTrue($u->fresh()->{'2fa_enabled'});

        $this->postJson('/api/settings/toggle-2fa', ['current_password' => 'Secret123'], $h)->assertOk();
        $this->assertFalse($u->fresh()->{'2fa_enabled'});
    }

    public function test_changing_the_phone_needs_the_password(): void
    {
        $u = $this->user('accountant', $this->schoolA, ['phone' => '0712345678']);
        $h = $this->as($u);

        $this->putJson('/api/settings/profile', ['phone' => '0787654321'], $h)->assertUnprocessable();
        $this->assertSame('0712345678', $u->fresh()->phone);

        $this->putJson('/api/settings/profile', ['phone' => '0787654321', 'current_password' => 'Secret123'], $h)->assertOk();
        $this->assertSame('0787654321', $u->fresh()->phone);
    }

    public function test_a_refused_draft_reveals_nothing_about_its_owner(): void
    {
        $other = $this->user('accountant', $this->schoolA);
        $draft = StudentDraft::create(['user_id' => $other->id, 'school_id' => $this->schoolA->id, 'first_name' => 'X']);
        $h = $this->as($this->user('accountant', $this->schoolA));

        $this->getJson("/api/student-drafts/{$draft->id}", $h)->assertForbidden()->assertJsonMissingPath('debug');
    }
}
