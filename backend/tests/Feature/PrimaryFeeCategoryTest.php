<?php

namespace Tests\Feature;

use App\Models\AuditLog;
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
        $u = User::factory()->create(['school_id' => $this->school->id, 'password' => 'Secret#12345']);
        $u->assignRole('accountant');
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('active_school');
        $this->withToken($u->createToken('t')->plainTextToken);

        return $u;
    }

    /** The password check that opens the fees for one save. */
    private function unlock(string $password = 'Secret#12345', bool $confirm = true)
    {
        return $this->postJson('/api/primary-fee-categories/unlock', ['password' => $password, 'confirm' => $confirm]);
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
        $this->unlock()->assertOk();
        $this->putJson('/api/primary-fee-categories', $this->payload(123_400_000))->assertOk();

        $this->assertSame(8, PrimaryFeeCategory::withoutGlobalScopes()->where('school_id', $this->school->id)->count());
        $this->assertSame(0, PrimaryFeeCategory::withoutGlobalScopes()->where('school_id', $this->other->id)->count());
        $this->assertSame(123_400_000, (int) PrimaryFeeCategory::withoutGlobalScopes()->where('school_id', $this->school->id)->first()->amount_cents);
    }

    public function test_bad_amounts_are_refused_and_nothing_is_saved(): void
    {
        $this->accountant();
        $this->unlock()->assertOk();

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
        $this->unlock()->assertOk();
        $this->putJson('/api/primary-fee-categories', $this->payload(10_000_000_000))->assertOk();
    }

    public function test_an_unknown_tier_or_category_is_refused(): void
    {
        $this->accountant();
        $this->unlock()->assertOk();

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
        $su = User::factory()->create(['school_id' => $this->school->id, 'password' => 'Secret#12345']);
        $su->assignRole('superadmin');
        $this->app['auth']->forgetGuards();
        $this->withToken($su->createToken('t')->plainTextToken);

        $this->postJson('/api/primary-fee-categories/unlock?school_id='.$this->other->id, ['password' => 'Secret#12345', 'confirm' => true])->assertOk();
        $this->putJson('/api/primary-fee-categories?school_id='.$this->other->id, $this->payload(5_000_000))->assertOk();
        $this->assertSame(8, PrimaryFeeCategory::withoutGlobalScopes()->where('school_id', $this->other->id)->count());
    }

    // ── the password lock ──

    public function test_saving_without_unlocking_is_refused_and_changes_nothing(): void
    {
        $this->accountant();

        $this->putJson('/api/primary-fee-categories', $this->payload())->assertStatus(423)->assertJsonPath('locked', true);
        $this->assertSame(0, PrimaryFeeCategory::withoutGlobalScopes()->count());
    }

    public function test_a_wrong_password_or_missing_confirmation_does_not_unlock(): void
    {
        $this->accountant();

        $this->unlock('not-the-password')->assertStatus(422);
        $this->unlock('Secret#12345', false)->assertStatus(422)->assertJsonValidationErrors('confirm');
        $this->postJson('/api/primary-fee-categories/unlock', ['confirm' => true])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->putJson('/api/primary-fee-categories', $this->payload())->assertStatus(423);
    }

    public function test_one_password_check_allows_one_save(): void
    {
        $this->accountant();
        $this->unlock()->assertOk()->assertJsonStructure(['unlocked_until']);

        $this->putJson('/api/primary-fee-categories', $this->payload(100_000_000))->assertOk();
        // the lock closes again after the save
        $this->putJson('/api/primary-fee-categories', $this->payload(200_000_000))->assertStatus(423);
        $this->assertSame(100_000_000, (int) PrimaryFeeCategory::withoutGlobalScopes()->first()->amount_cents);
    }

    public function test_locking_again_withdraws_the_permission(): void
    {
        $this->accountant();
        $this->unlock()->assertOk();
        $this->deleteJson('/api/primary-fee-categories/unlock')->assertOk();

        $this->putJson('/api/primary-fee-categories', $this->payload())->assertStatus(423);
    }

    public function test_the_permission_belongs_to_the_person_who_gave_the_password(): void
    {
        $this->accountant();
        $this->unlock()->assertOk();

        // a different accountant of the same school has not entered a password
        $this->accountant();
        $this->putJson('/api/primary-fee-categories', $this->payload())->assertStatus(423);
    }

    public function test_guessing_the_password_is_slowed_down(): void
    {
        $this->accountant();
        foreach (range(1, 5) as $i) {
            $this->unlock('wrong-'.$i)->assertStatus(422);
        }

        $this->unlock('Secret#12345')->assertStatus(429);
    }

    public function test_every_change_is_recorded_with_what_it_was_before(): void
    {
        $this->accountant();
        $this->unlock()->assertOk();
        $this->putJson('/api/primary-fee-categories', $this->payload(123_400_000))->assertOk();

        $log = AuditLog::where('action', 'primary_fees.updated')->first();
        $this->assertNotNull($log);
        $this->assertSame(123_400_000, (int) $log->after['std_1_3.hostel']);
        $this->assertNotNull(AuditLog::where('action', 'primary_fees.unlocked')->first());
    }
}
