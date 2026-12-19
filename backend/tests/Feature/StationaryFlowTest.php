<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Stationery stock is registered in Inventory by finance staff; teachers request it; finance approves and gives it out. */
class StationaryFlowTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['accountant', 'owner', 'superadmin', 'teacher_pri', 'parent'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $this->school = School::create(['name' => 'Msingi', 'code' => 'MSG', 'slug' => 'msingi', 'level' => 'primary']);
    }

    private function as(string $role): User
    {
        $u = User::factory()->create(['school_id' => $this->school->id]);
        $u->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('active_school');
        $this->withToken($u->createToken('t')->plainTextToken);

        return $u;
    }

    public function test_the_accountant_registers_stationery_the_teacher_requests_and_it_is_given_out(): void
    {
        $this->as('accountant');
        $id = $this->postJson('/api/inventory/items', ['name' => 'Chalk', 'unit' => 'box', 'quantity' => 20, 'reorder_level' => 5])
            ->assertCreated()->json('id');
        $this->assertSame('consumable', InventoryItem::withoutGlobalScopes()->find($id)->type);

        $teacher = $this->as('teacher_pri');
        $this->getJson('/api/stationary/items')->assertOk()->assertJsonFragment(['id' => $id, 'name' => 'Chalk']);
        $reqId = $this->postJson('/api/stationary', ['item_id' => $id, 'quantity_requested' => 2, 'reason' => 'Class 3'])->assertCreated()->json('id');

        $this->as('accountant');
        $this->getJson('/api/stationary')->assertOk()->assertJsonFragment(['id' => $reqId]);
        $this->postJson("/api/stationary/{$reqId}/approve")->assertOk();
        $this->postJson("/api/stationary/{$reqId}/provide", ['quantity_provided' => 2])->assertOk();

        $this->assertEquals(18, InventoryItem::withoutGlobalScopes()->find($id)->quantity);
        $this->assertNotNull($teacher);
    }

    public function test_a_teacher_cannot_register_stock_and_an_out_of_stock_item_is_not_offered(): void
    {
        $this->as('teacher_pri');
        $this->postJson('/api/inventory/items', ['name' => 'Pens', 'unit' => 'box', 'quantity' => 5])->assertForbidden();

        $this->as('accountant');
        $this->postJson('/api/inventory/items', ['name' => 'Empty', 'unit' => 'box', 'quantity' => 0])->assertCreated();

        $this->as('teacher_pri');
        $this->getJson('/api/stationary/items')->assertOk()->assertJsonMissing(['name' => 'Empty']);
    }
}
