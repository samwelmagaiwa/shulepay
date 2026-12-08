<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseChangeRequest;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpenseChangeRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;

    private User $owner;

    private Expense $expense;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['accountant', 'owner', 'parent', 'superadmin'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $school = School::create(['name' => 'Msingi', 'code' => 'MSG', 'slug' => 'msingi', 'level' => 'primary']);
        $this->accountant = User::factory()->create(['school_id' => $school->id]);
        $this->accountant->assignRole('accountant');
        $this->owner = User::factory()->create(['school_id' => $school->id]);
        $this->owner->assignRole('owner');
        $cat = ExpenseCategory::create(['school_id' => $school->id, 'name' => 'Umeme', 'type' => 'operational']);
        $this->expense = Expense::create([
            'school_id' => $school->id, 'category_id' => $cat->id, 'amount_cents' => 10000, 'description' => 'Bili',
            'expense_date' => '2026-01-10', 'status' => 'approved', 'recorded_by' => $this->accountant->id,
        ]);
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($u->createToken('t')->plainTextToken);
    }

    public function test_accountant_edit_of_approved_expense_becomes_a_request(): void
    {
        $this->as($this->accountant)->putJson("/api/expenses/{$this->expense->id}", ['amount_cents' => 25000, 'reason' => 'Bili halisi ilikuwa kubwa'])
            ->assertStatus(202)->assertJsonPath('pending_approval', true);

        $this->assertEquals(10000, $this->expense->fresh()->amount_cents->cents());
        $this->assertDatabaseHas('expense_change_requests', ['expense_id' => $this->expense->id, 'status' => 'pending']);
        $this->assertDatabaseHas('school_notifications', ['type' => 'expense_change_request', 'recipient_role' => 'owner']);
    }

    public function test_reason_required_and_no_duplicate_pending(): void
    {
        $this->as($this->accountant)->putJson("/api/expenses/{$this->expense->id}", ['amount_cents' => 25000])->assertStatus(422);
        $this->as($this->accountant)->putJson("/api/expenses/{$this->expense->id}", ['amount_cents' => 25000, 'reason' => 'sababu nzuri'])->assertStatus(202);
        $this->as($this->accountant)->putJson("/api/expenses/{$this->expense->id}", ['amount_cents' => 26000, 'reason' => 'sababu nzuri'])->assertStatus(422);
    }

    public function test_future_dates_are_refused(): void
    {
        $this->as($this->accountant)->postJson('/api/expenses', [
            'category_id' => $this->expense->category_id, 'amount_cents' => 100, 'description' => 'x',
            'expense_date' => now()->addDays(3)->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('expense_date');
    }

    public function test_only_owner_decides_and_approval_applies_the_change(): void
    {
        $this->as($this->accountant)->putJson("/api/expenses/{$this->expense->id}", ['description' => 'Bili ya umeme', 'reason' => 'jina sahihi'])->assertStatus(202);
        $id = ExpenseChangeRequest::first()->id;

        $this->as($this->accountant)->postJson("/api/expense-change-requests/{$id}/approve")->assertForbidden();
        $this->as($this->owner)->postJson("/api/expense-change-requests/{$id}/approve")->assertOk();

        $this->assertSame('Bili ya umeme', $this->expense->fresh()->description);
        $this->as($this->owner)->postJson("/api/expense-change-requests/{$id}/approve")->assertStatus(422);
    }

    public function test_owner_rejection_needs_reason_and_leaves_expense_alone(): void
    {
        $this->as($this->accountant)->putJson("/api/expenses/{$this->expense->id}", ['description' => 'Nyingine', 'reason' => 'jina sahihi'])->assertStatus(202);
        $id = ExpenseChangeRequest::first()->id;

        $this->as($this->owner)->postJson("/api/expense-change-requests/{$id}/reject", [])->assertStatus(422);
        $this->as($this->owner)->postJson("/api/expense-change-requests/{$id}/reject", ['reason' => 'Hakuna ushahidi'])->assertOk();
        $this->assertSame('Bili', $this->expense->fresh()->description);
    }

    public function test_owner_edits_approved_expense_directly(): void
    {
        $this->as($this->owner)->putJson("/api/expenses/{$this->expense->id}", ['description' => 'Direct'])->assertOk();
        $this->assertSame('Direct', $this->expense->fresh()->description);
    }

    public function test_a_category_of_another_school_is_refused(): void
    {
        $other = School::create(['name' => 'Nyingine', 'code' => 'OTH', 'slug' => 'nyingine', 'level' => 'primary']);
        $foreign = ExpenseCategory::create(['school_id' => $other->id, 'name' => 'Ngeni', 'type' => 'operational']);

        $this->as($this->accountant)->putJson("/api/expenses/{$this->expense->id}", ['category_id' => $foreign->id, 'reason' => 'sababu nzuri'])
            ->assertStatus(422)->assertJsonValidationErrors('category_id');
    }

    public function test_sql_in_the_status_filter_is_ignored(): void
    {
        $this->as($this->owner)->getJson("/api/expense-change-requests?status=pending'%20OR%201=1--")->assertOk();
    }

    public function test_owner_expense_is_approved_at_once_but_accountant_expense_waits(): void
    {
        $payload = ['category_id' => $this->expense->category_id, 'amount_cents' => 500, 'description' => 'Mafuta', 'expense_date' => now()->toDateString()];

        $this->as($this->owner)->postJson('/api/expenses', $payload)->assertCreated()->assertJsonPath('status', 'approved');
        $this->as($this->accountant)->postJson('/api/expenses', $payload)->assertCreated()->assertJsonPath('status', 'pending');

        $own = Expense::where('recorded_by', $this->owner->id)->first();
        $this->assertSame($this->owner->id, $own->approved_by);
        $this->assertNotNull($own->approved_at);
    }
}
