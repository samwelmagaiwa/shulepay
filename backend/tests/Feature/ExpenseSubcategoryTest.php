<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseChangeRequest;
use App\Models\ExpenseSubcategory;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Optional sub-categories under an expense category, and the expenses filed under them. */
class ExpenseSubcategoryTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $accountant;

    private ExpenseCategory $food;

    private ExpenseCategory $stationery;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['accountant', 'owner', 'parent', 'superadmin'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $this->school = School::create(['name' => 'Msingi', 'code' => 'MSG', 'slug' => 'msingi', 'level' => 'primary']);
        $this->owner = User::factory()->create(['school_id' => $this->school->id]);
        $this->owner->assignRole('owner');
        $this->accountant = User::factory()->create(['school_id' => $this->school->id]);
        $this->accountant->assignRole('accountant');
        $this->food = ExpenseCategory::create(['school_id' => $this->school->id, 'name' => 'Food', 'type' => 'operational']);
        $this->stationery = ExpenseCategory::create(['school_id' => $this->school->id, 'name' => 'Stationery', 'type' => 'operational']);
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('active_school');

        return $this->withToken($u->createToken('t')->plainTextToken);
    }

    private function sub(string $name, ?ExpenseCategory $cat = null, ?School $school = null): ExpenseSubcategory
    {
        $cat ??= $this->food;

        return ExpenseSubcategory::withoutGlobalScopes()->create(['school_id' => ($school ?? $this->school)->id, 'category_id' => $cat->id, 'name' => $name]);
    }

    private function body(array $over = []): array
    {
        return $over + ['category_id' => $this->food->id, 'amount_cents' => 5000, 'description' => 'Shopping', 'expense_date' => now()->toDateString()];
    }

    private function expense(?ExpenseSubcategory $sub = null, string $status = 'pending'): Expense
    {
        return Expense::create([
            'school_id' => $this->school->id, 'category_id' => ($sub?->category_id ?? $this->food->id), 'subcategory_id' => $sub?->id,
            'amount_cents' => 100, 'description' => 'x', 'expense_date' => '2026-01-09', 'status' => $status, 'recorded_by' => $this->owner->id,
        ]);
    }

    // ── the sub-categories themselves ──

    public function test_a_sub_category_is_added_and_listed_with_its_category_only(): void
    {
        $this->as($this->owner)->postJson("/api/expense-categories/{$this->food->id}/subcategories", ['name' => '  Cooking oil ', 'description' => 'Oil for the kitchen'])
            ->assertCreated()->assertJsonPath('name', 'Cooking oil');

        $list = $this->as($this->owner)->getJson('/api/expense-categories')->assertOk()->json();
        $food = collect($list['data'] ?? $list)->firstWhere('id', $this->food->id);
        $stationery = collect($list['data'] ?? $list)->firstWhere('id', $this->stationery->id);

        $this->assertSame(['Cooking oil'], array_column($food['subcategories'], 'name'));
        $this->assertSame([], $stationery['subcategories']);     // not every category has sub-categories
        $this->assertDatabaseHas('expense_subcategories', ['category_id' => $this->food->id, 'school_id' => $this->school->id, 'name' => 'Cooking oil']);
    }

    public function test_an_accountant_can_add_one_too(): void
    {
        $this->as($this->accountant)->postJson("/api/expense-categories/{$this->food->id}/subcategories", ['name' => 'Bread'])->assertCreated();
    }

    public function test_a_name_is_unique_inside_its_category_whatever_the_case_or_spaces(): void
    {
        $this->sub('Bread');

        $this->as($this->owner)->postJson("/api/expense-categories/{$this->food->id}/subcategories", ['name' => ' BREAD '])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        // the same name under another category is a different thing
        $this->as($this->owner)->postJson("/api/expense-categories/{$this->stationery->id}/subcategories", ['name' => 'Bread'])->assertCreated();
        $this->assertSame(2, ExpenseSubcategory::count());
    }

    public function test_a_blank_or_missing_name_is_refused(): void
    {
        foreach ([[], ['name' => ''], ['name' => '   ']] as $payload) {
            $this->as($this->owner)->postJson("/api/expense-categories/{$this->food->id}/subcategories", $payload)->assertStatus(422)->assertJsonValidationErrors('name');
        }
        $this->assertSame(0, ExpenseSubcategory::count());
    }

    public function test_sql_in_a_name_is_stored_as_plain_text(): void
    {
        $evil = "x'); DROP TABLE expenses;--";
        $this->as($this->owner)->postJson("/api/expense-categories/{$this->food->id}/subcategories", ['name' => $evil])->assertCreated();

        $this->assertSame($evil, ExpenseSubcategory::first()->name);
        $this->assertTrue(Schema::hasTable('expenses'));
    }

    public function test_nobody_adds_to_a_category_of_another_school(): void
    {
        $other = School::create(['name' => 'Nyingine', 'code' => 'OTH', 'slug' => 'nyingine', 'level' => 'primary']);
        $theirs = ExpenseCategory::create(['school_id' => $other->id, 'name' => 'Food', 'type' => 'operational']);

        $this->as($this->owner)->postJson("/api/expense-categories/{$theirs->id}/subcategories", ['name' => 'Bread'])->assertForbidden();
        $this->assertSame(0, ExpenseSubcategory::count());
    }

    public function test_a_sub_category_of_another_school_cannot_be_renamed_or_removed(): void
    {
        $other = School::create(['name' => 'Nyingine', 'code' => 'OTH', 'slug' => 'nyingine', 'level' => 'primary']);
        $theirsCat = ExpenseCategory::create(['school_id' => $other->id, 'name' => 'Food', 'type' => 'operational']);
        $theirs = $this->sub('Bread', $theirsCat, $other);

        $this->as($this->owner)->putJson("/api/expense-subcategories/{$theirs->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->as($this->owner)->deleteJson("/api/expense-subcategories/{$theirs->id}")->assertNotFound();
        $this->assertSame('Bread', $theirs->fresh()->name);
    }

    public function test_a_sub_category_is_renamed_and_an_unused_one_deleted(): void
    {
        $bread = $this->sub('Bread');
        $this->sub('Rice');

        $this->as($this->owner)->putJson("/api/expense-subcategories/{$bread->id}", ['name' => 'Bakery'])->assertOk()->assertJsonPath('name', 'Bakery');
        $this->as($this->owner)->putJson("/api/expense-subcategories/{$bread->id}", ['name' => 'rice'])->assertStatus(422);   // taken by Rice
        $this->as($this->owner)->deleteJson("/api/expense-subcategories/{$bread->id}")->assertOk();
        $this->assertDatabaseMissing('expense_subcategories', ['id' => $bread->id]);
    }

    public function test_a_sub_category_in_use_cannot_be_deleted(): void
    {
        $bread = $this->sub('Bread');
        $this->expense($bread);

        $this->as($this->owner)->deleteJson("/api/expense-subcategories/{$bread->id}")
            ->assertStatus(422)->assertJsonPath('expenses_count', 1);
        $this->assertNotNull($bread->fresh());
    }

    public function test_deleting_an_unused_category_takes_its_sub_categories_along_but_a_used_one_keeps_them(): void
    {
        $this->sub('Bread');
        $this->as($this->owner)->deleteJson("/api/expense-categories/{$this->food->id}")->assertOk();
        $this->assertSame(0, ExpenseSubcategory::count());

        $used = ExpenseCategory::create(['school_id' => $this->school->id, 'name' => 'Fuel2', 'type' => 'operational']);
        $keep = $this->sub('Diesel', $used);
        Expense::create(['school_id' => $this->school->id, 'category_id' => $used->id, 'amount_cents' => 1, 'description' => 'x', 'expense_date' => '2026-01-09', 'status' => 'pending', 'recorded_by' => $this->owner->id]);
        $this->as($this->owner)->deleteJson("/api/expense-categories/{$used->id}")->assertStatus(422);
        $this->assertNotNull($keep->fresh());
    }

    // ── expenses under a sub-category ──

    public function test_an_expense_is_filed_under_a_sub_category(): void
    {
        $bread = $this->sub('Bread');

        $this->as($this->accountant)->postJson('/api/expenses', $this->body(['subcategory_id' => $bread->id]))
            ->assertCreated()->assertJsonPath('subcategory_id', $bread->id)->assertJsonPath('subcategory_name', 'Bread')->assertJsonPath('category_id', $this->food->id);
    }

    public function test_the_sub_category_is_optional(): void
    {
        $this->sub('Bread');

        $r = $this->as($this->accountant)->postJson('/api/expenses', $this->body())->assertCreated();
        $this->assertNull($r->json('subcategory_id'));
        // a category that has none at all
        $r = $this->as($this->accountant)->postJson('/api/expenses', $this->body(['category_id' => $this->stationery->id]))->assertCreated();
        $this->assertNull($r->json('subcategory_id'));
    }

    public function test_a_sub_category_of_a_different_category_or_school_or_nothing_is_refused(): void
    {
        $pens = $this->sub('Pens', $this->stationery);
        $other = School::create(['name' => 'Nyingine', 'code' => 'OTH', 'slug' => 'nyingine', 'level' => 'primary']);
        $foreign = $this->sub('Bread', $this->food, $other);   // right category name-wise, wrong school

        foreach ([$pens->id, $foreign->id, 999999] as $id) {
            $this->as($this->accountant)->postJson('/api/expenses', $this->body(['subcategory_id' => $id]))
                ->assertStatus(422)->assertJsonValidationErrors('subcategory_id');
        }
        $this->assertSame(0, Expense::count());
    }

    public function test_moving_an_expense_to_another_category_clears_its_old_sub_category(): void
    {
        $bread = $this->sub('Bread');
        $e = $this->expense($bread);

        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['category_id' => $this->stationery->id])
            ->assertOk()->assertJsonPath('subcategory_id', null);
        $this->assertNull($e->fresh()->subcategory_id);
    }

    public function test_moving_to_another_category_with_one_of_its_sub_categories_works(): void
    {
        $e = $this->expense($this->sub('Bread'));
        $pens = $this->sub('Pens', $this->stationery);

        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['category_id' => $this->stationery->id, 'subcategory_id' => $pens->id])
            ->assertOk()->assertJsonPath('subcategory_name', 'Pens');
    }

    public function test_editing_something_else_keeps_the_sub_category_and_null_clears_it(): void
    {
        $bread = $this->sub('Bread');
        $e = $this->expense($bread);

        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['description' => 'New text'])->assertOk()->assertJsonPath('subcategory_id', $bread->id);
        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['subcategory_id' => null])->assertOk()->assertJsonPath('subcategory_id', null);
    }

    public function test_the_list_filters_by_sub_category(): void
    {
        $bread = $this->sub('Bread');
        $rice = $this->sub('Rice');
        $this->expense($bread);
        $this->expense($rice);
        $this->expense($rice);

        $rows = $this->as($this->owner)->getJson('/api/expenses?subcategory_id='.$rice->id)->assertOk()->json('data');

        $this->assertCount(2, $rows);
        $this->assertSame(['Rice'], array_values(array_unique(array_column($rows, 'subcategory_name'))));
    }

    public function test_the_accountant_changes_the_sub_category_of_an_approved_expense_by_request(): void
    {
        $bread = $this->sub('Bread');
        $rice = $this->sub('Rice');
        $e = $this->expense($bread, 'approved');

        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['subcategory_id' => $rice->id, 'reason' => 'Filed wrongly'])->assertStatus(202);
        $this->assertSame($bread->id, $e->fresh()->subcategory_id);

        $id = ExpenseChangeRequest::first()->id;
        $this->as($this->owner)->postJson("/api/expense-change-requests/{$id}/approve")->assertOk();
        $this->assertSame($rice->id, $e->fresh()->subcategory_id);
    }

    public function test_an_approval_is_refused_when_the_requested_sub_category_has_gone(): void
    {
        $rice = $this->sub('Rice');
        $e = $this->expense($this->sub('Bread'), 'approved');

        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['subcategory_id' => $rice->id, 'reason' => 'Filed wrongly'])->assertStatus(202);
        $rice->delete();

        $id = ExpenseChangeRequest::first()->id;
        $this->as($this->owner)->postJson("/api/expense-change-requests/{$id}/approve")->assertStatus(422);
    }

    // ── access control and tampering ──

    public function test_a_parent_account_cannot_touch_sub_categories(): void
    {
        $sub = $this->sub('Bread');
        $parent = User::factory()->create(['school_id' => $this->school->id]);
        $parent->assignRole('parent');

        $this->as($parent)->postJson("/api/expense-categories/{$this->food->id}/subcategories", ['name' => 'X'])->assertForbidden();
        $this->as($parent)->putJson("/api/expense-subcategories/{$sub->id}", ['name' => 'X'])->assertForbidden();
        $this->as($parent)->deleteJson("/api/expense-subcategories/{$sub->id}")->assertForbidden();
        $this->assertSame('Bread', $sub->fresh()->name);
    }

    public function test_nobody_signed_out_can_reach_them(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/expense-categories/{$this->food->id}/subcategories", ['name' => 'X'])->assertUnauthorized();
    }

    public function test_school_and_category_in_the_request_body_are_ignored(): void
    {
        $other = School::create(['name' => 'Nyingine', 'code' => 'OTH', 'slug' => 'nyingine', 'level' => 'primary']);

        $this->as($this->owner)->postJson("/api/expense-categories/{$this->food->id}/subcategories", [
            'name' => 'Bread', 'school_id' => $other->id, 'category_id' => $this->stationery->id,
        ])->assertCreated();

        $sub = ExpenseSubcategory::withoutGlobalScopes()->first();
        $this->assertSame($this->school->id, (int) $sub->school_id);
        $this->assertSame($this->food->id, (int) $sub->category_id);

        // an update cannot move it to another category or school either
        $this->as($this->owner)->putJson("/api/expense-subcategories/{$sub->id}", ['name' => 'Bakery', 'category_id' => $this->stationery->id, 'school_id' => $other->id])->assertOk();
        $sub->refresh();
        $this->assertSame($this->food->id, (int) $sub->category_id);
        $this->assertSame($this->school->id, (int) $sub->school_id);
    }

    public function test_a_very_long_name_is_refused(): void
    {
        $this->as($this->owner)->postJson("/api/expense-categories/{$this->food->id}/subcategories", ['name' => str_repeat('a', 151)])->assertStatus(422);
    }
}
