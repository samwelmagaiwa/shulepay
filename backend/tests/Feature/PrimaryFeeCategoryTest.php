<?php

namespace Tests\Feature;

use App\Models\PrimaryFeeCategory;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Defined Primary Fees: the fixed fee of each service category, per class tier, per school. */
class PrimaryFeeCategoryTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private School $other;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['accountant', 'superadmin'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $this->school = School::create(['name' => 'Msingi', 'code' => 'MSG', 'slug' => 'msingi', 'level' => 'primary']);
        $this->other = School::create(['name' => 'Nyingine', 'code' => 'OTH', 'slug' => 'nyingine', 'level' => 'primary']);
    }

    private function accountant(): User
    {
        $u = User::factory()->create(['school_id' => $this->school->id]);
        $u->assignRole('accountant');
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('active_school');
        $this->withToken($u->createToken('t')->plainTextToken);

        return $u;
    }

    private function payload(int $amount = 100_000_000, array $over = []): array
    {
        $rows = fn () => array_map(fn ($c) => ['category' => $c, 'amount_cents' => $amount], ['day_transport_food', 'hostel', 'day_food_only', 'day_none']);

        return ['tiers' => ['std_1_3' => $rows(), 'std_4_6' => $rows()]] + $over;
    }

    public function test_the_page_reads_all_four_categories_for_both_tiers_with_defaults_first(): void
    {
        $this->accountant();
        $r = $this->getJson('/api/primary-fee-categories')->assertOk();

        $this->assertSame(['day_transport_food', 'hostel', 'day_food_only', 'day_none'], array_column($r->json('tiers.std_1_3'), 'category'));
        $this->assertCount(4, $r->json('tiers.std_4_6'));
    }

    public function test_saving_stores_the_amounts_for_the_active_school_only(): void
    {
        $this->accountant();
        $this->putJson('/api/primary-fee-categories', $this->payload(123_400_000))->assertOk();

        $this->assertSame(8, PrimaryFeeCategory::withoutGlobalScopes()->where('school_id', $this->school->id)->count());
        $this->assertSame(0, PrimaryFeeCategory::withoutGlobalScopes()->where('school_id', $this->other->id)->count());
        $this->assertSame(123_400_000, (int) PrimaryFeeCategory::withoutGlobalScopes()->where('school_id', $this->school->id)->first()->amount_cents);
    }

    public function test_bad_amounts_are_refused_and_nothing_is_saved(): void
    {
        $this->accountant();

        foreach ([-1, 'abc', 1.5, null, 10_000_000_001] as $bad) {
            $body = $this->payload();
            $body['tiers']['std_1_3'][0]['amount_cents'] = $bad;
            $this->putJson('/api/primary-fee-categories', $body)->assertStatus(422);
        }
        $this->assertSame(0, PrimaryFeeCategory::withoutGlobalScopes()->count());
    }

    public function test_the_largest_allowed_amount_is_accepted(): void
    {
        $this->accountant();
        $this->putJson('/api/primary-fee-categories', $this->payload(10_000_000_000))->assertOk();
    }

    public function test_an_unknown_tier_or_category_is_refused(): void
    {
        $this->accountant();

        $this->putJson('/api/primary-fee-categories', ['tiers' => ['std_7' => [['category' => 'hostel', 'amount_cents' => 1]]]])->assertStatus(422);

        $body = $this->payload();
        $body['tiers']['std_1_3'][0]['category'] = 'free_for_all';
        $this->putJson('/api/primary-fee-categories', $body)->assertStatus(422);
        $this->assertSame(0, PrimaryFeeCategory::withoutGlobalScopes()->count());
    }

    public function test_another_schools_fees_cannot_be_read_or_changed_by_naming_its_id(): void
    {
        $this->accountant();
        PrimaryFeeCategory::withoutGlobalScopes()->create(['school_id' => $this->other->id, 'class_tier' => 'std_1_3', 'category' => 'hostel', 'amount_cents' => 777_000_000]);

        $this->getJson('/api/primary-fee-categories?school_id='.$this->other->id)->assertForbidden();
        $this->putJson('/api/primary-fee-categories?school_id='.$this->other->id, $this->payload(1))->assertForbidden();
        $this->assertSame(777_000_000, (int) PrimaryFeeCategory::withoutGlobalScopes()->where('school_id', $this->other->id)->value('amount_cents'));
    }

    public function test_a_superadmin_can_name_any_school(): void
    {
        $su = User::factory()->create(['school_id' => $this->school->id]);
        $su->assignRole('superadmin');
        $this->app['auth']->forgetGuards();
        $this->withToken($su->createToken('t')->plainTextToken);

        $this->putJson('/api/primary-fee-categories?school_id='.$this->other->id, $this->payload(5_000_000))->assertOk();
        $this->assertSame(8, PrimaryFeeCategory::withoutGlobalScopes()->where('school_id', $this->other->id)->count());
    }
}
