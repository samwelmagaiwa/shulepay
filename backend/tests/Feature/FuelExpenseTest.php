<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseChangeRequest;
use App\Models\School;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Transport\FuelExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** A fuel expense names its vehicle, and the Fuel tab reads those expenses back per plate number. */
class FuelExpenseTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $accountant;

    private User $owner;

    private ExpenseCategory $fuel;

    private ExpenseCategory $other;

    private Vehicle $bus;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['accountant', 'owner', 'parent', 'superadmin'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $this->school = School::create(['name' => 'Msingi', 'code' => 'MSG', 'slug' => 'msingi', 'level' => 'primary']);
        $this->accountant = User::factory()->create(['school_id' => $this->school->id]);
        $this->accountant->assignRole('accountant');
        $this->owner = User::factory()->create(['school_id' => $this->school->id]);
        $this->owner->assignRole('owner');
        $this->fuel = ExpenseCategory::create(['school_id' => $this->school->id, 'name' => 'Fuels', 'type' => 'operational']);
        $this->other = ExpenseCategory::create(['school_id' => $this->school->id, 'name' => 'Stationery', 'type' => 'operational']);
        $this->bus = $this->makeVehicle($this->school, 'T 1999 CRW');
    }

    private function makeVehicle(School $school, string $plate): Vehicle
    {
        return Vehicle::create(['school_id' => $school->id, 'plate_number' => $plate, 'make' => 'Isuzu', 'model' => 'NQR', 'year' => 2020, 'capacity' => 30, 'type' => 'bus']);
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('active_school');   // one app serves every request of a test; each starts without a school

        return $this->withToken($u->createToken('t')->plainTextToken);
    }

    private function body(array $over = []): array
    {
        return $over + ['category_id' => $this->fuel->id, 'amount_cents' => 14_704_800, 'description' => 'Diesel', 'expense_date' => now()->toDateString(), 'vehicle_id' => $this->bus->id, 'litres' => 48.76];
    }

    private function fill(string $date, int $cents, ?Vehicle $v = null, string $status = 'approved'): Expense
    {
        return Expense::create([
            'school_id' => $this->school->id, 'category_id' => $this->fuel->id, 'amount_cents' => $cents, 'description' => 'Diesel',
            'expense_date' => $date, 'status' => $status, 'vehicle_id' => ($v ?? $this->bus)->id, 'recorded_by' => $this->owner->id,
        ]);
    }

    public function test_category_names_that_count_as_fuel(): void
    {
        foreach (['Fuel', 'FUELS', 'fuels', 'Mafuta', 'Fuel & oil'] as $name) {
            $this->assertTrue(FuelExpenseService::isFuelName($name), $name);
        }
        foreach (['Stationery', 'Refuelling hall', 'Umeme', '', null] as $name) {
            $this->assertFalse(FuelExpenseService::isFuelName($name), (string) $name);
        }
    }

    public function test_a_fuel_expense_without_a_vehicle_is_refused(): void
    {
        $this->as($this->accountant)->postJson('/api/expenses', $this->body(['vehicle_id' => null]))
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        $this->assertSame(0, Expense::count());
    }

    public function test_a_fuel_expense_with_a_vehicle_is_saved_with_its_plate(): void
    {
        $this->as($this->accountant)->postJson('/api/expenses', $this->body())
            ->assertCreated()->assertJsonPath('vehicle_id', $this->bus->id)->assertJsonPath('vehicle_plate', 'T 1999 CRW');
    }

    public function test_a_vehicle_of_another_school_is_refused(): void
    {
        $other = School::create(['name' => 'Nyingine', 'code' => 'OTH', 'slug' => 'nyingine', 'level' => 'primary']);
        $foreign = $this->makeVehicle($other, 'T 111 AAA');

        $this->as($this->accountant)->postJson('/api/expenses', $this->body(['vehicle_id' => $foreign->id]))
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        $this->as($this->accountant)->postJson('/api/expenses', $this->body(['vehicle_id' => 999999]))
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
    }

    public function test_other_categories_need_and_keep_no_vehicle(): void
    {
        $r = $this->as($this->accountant)->postJson('/api/expenses', $this->body(['category_id' => $this->other->id]))->assertCreated();
        $this->assertNull($r->json('vehicle_id'));
    }

    public function test_an_old_fuel_expense_without_a_vehicle_must_get_one_when_edited(): void
    {
        $e = Expense::create(['school_id' => $this->school->id, 'category_id' => $this->fuel->id, 'amount_cents' => 100, 'description' => 'Old', 'expense_date' => '2026-01-09', 'status' => 'pending', 'recorded_by' => $this->owner->id]);

        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['description' => 'Old fuel'])->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['vehicle_id' => $this->bus->id])->assertOk()->assertJsonPath('vehicle_plate', 'T 1999 CRW');
    }

    public function test_moving_an_expense_out_of_fuel_clears_the_vehicle(): void
    {
        $e = $this->fill('2026-01-09', 100, null, 'pending');

        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['category_id' => $this->other->id])->assertOk()->assertJsonPath('vehicle_id', null);
    }

    public function test_the_accountant_changes_the_vehicle_of_an_approved_expense_by_request(): void
    {
        $van = $this->makeVehicle($this->school, 'T 222 BBB');
        $e = $this->fill('2026-01-09', 100);

        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['vehicle_id' => $van->id, 'reason' => 'Wrong bus picked'])->assertStatus(202);
        $this->assertSame($this->bus->id, $e->fresh()->vehicle_id);

        $id = ExpenseChangeRequest::first()->id;
        $this->as($this->owner)->postJson("/api/expense-change-requests/{$id}/approve")->assertOk();
        $this->assertSame($van->id, $e->fresh()->vehicle_id);
    }

    public function test_the_report_gives_dates_costs_and_days_between_fills(): void
    {
        $this->fill('2026-01-09', 14_941_000);
        $this->fill('2026-01-15', 14_902_100);
        $this->fill('2026-01-19', 14_686_200);
        $this->fill('2026-01-21', 14_704_800);
        $this->fill('2026-01-23', 99_999_900, null, 'pending');   // not spending yet
        $this->fill('2026-01-25', 50_000_000, null, 'rejected');

        $data = $this->as($this->owner)->getJson('/api/transport/fuel/from-expenses')->assertOk()->json('data');

        $this->assertCount(1, $data['vehicles']);
        $v = $data['vehicles'][0];
        $this->assertSame('T 1999 CRW', $v['plate_number']);
        $this->assertSame(4, $v['fills']);
        $this->assertSame(14_941_000 + 14_902_100 + 14_686_200 + 14_704_800, $v['total_cents']);
        $this->assertSame(['2026-01-21', '2026-01-19', '2026-01-15', '2026-01-09'], array_column($v['rows'], 'date'));
        $this->assertSame([2, 4, 6, null], array_column($v['rows'], 'days_since_previous'));
        $this->assertEquals(4.0, $v['avg_days_between']);
        // 12 days between the first and the last fill; everything but the last fill was used up in them.
        $this->assertSame((int) round((14_941_000 + 14_902_100 + 14_686_200) / 12), $v['cost_per_day_cents']);
        $this->assertSame('expenses', $v['rows'][0]['source']);
        $this->assertSame(1, $data['pending_count']);
        $this->assertSame(4, $data['total']['fills']);
    }

    public function test_a_period_cuts_the_rows_but_the_first_row_keeps_its_gap(): void
    {
        $this->fill('2026-01-09', 100);
        $this->fill('2026-01-15', 200);
        $this->fill('2026-01-19', 300);

        $v = $this->as($this->owner)->getJson('/api/transport/fuel/from-expenses?from=2026-01-15&to=2026-01-31')->json('data.vehicles.0');

        $this->assertSame(2, $v['fills']);
        $this->assertSame(500, $v['total_cents']);
        $this->assertSame([4, 6], array_column($v['rows'], 'days_since_previous'));
    }

    public function test_vehicles_are_separate_and_unassigned_old_expenses_are_counted(): void
    {
        $van = $this->makeVehicle($this->school, 'T 222 BBB');
        $this->fill('2026-01-09', 100);
        $this->fill('2026-01-10', 700, $van);
        Expense::create(['school_id' => $this->school->id, 'category_id' => $this->fuel->id, 'amount_cents' => 900, 'description' => 'Old', 'expense_date' => '2026-01-05', 'status' => 'approved', 'recorded_by' => $this->owner->id]);
        Expense::create(['school_id' => $this->school->id, 'category_id' => $this->other->id, 'amount_cents' => 5000, 'description' => 'Pens', 'expense_date' => '2026-01-05', 'status' => 'approved', 'recorded_by' => $this->owner->id]);

        $data = $this->as($this->owner)->getJson('/api/transport/fuel/from-expenses')->json('data');

        $this->assertSame(['T 1999 CRW', 'T 222 BBB'], array_column($data['vehicles'], 'plate_number'));
        $this->assertSame(['count' => 1, 'cost_cents' => 900], $data['unassigned']);

        $one = $this->as($this->owner)->getJson('/api/transport/fuel/from-expenses?vehicle_id='.$van->id)->json('data');
        $this->assertCount(1, $one['vehicles']);
        $this->assertSame(700, $one['vehicles'][0]['total_cents']);
    }

    public function test_no_fuel_category_gives_an_empty_report(): void
    {
        $this->fuel->delete();

        $this->as($this->owner)->getJson('/api/transport/fuel/from-expenses')->assertOk()->assertJsonPath('data.vehicles', []);
    }

    public function test_an_expense_cannot_borrow_a_vehicle_of_another_school_even_for_a_superadmin(): void
    {
        $other = School::create(['name' => 'Nyingine', 'code' => 'OTH', 'slug' => 'nyingine', 'level' => 'primary']);
        $foreign = $this->makeVehicle($other, 'T 333 CCC');
        $super = User::factory()->create(['school_id' => null]);
        $super->assignRole('superadmin');

        // working inside this school: the other school's bus is refused
        $this->as($super)->withHeader('X-School-Id', (string) $this->school->id)
            ->postJson('/api/expenses', $this->body(['vehicle_id' => $foreign->id]))->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        // its own school's bus is fine
        $this->as($super)->withHeader('X-School-Id', (string) $this->school->id)
            ->postJson('/api/expenses', $this->body())->assertCreated()->assertJsonPath('school_id', $this->school->id);
        // "all schools" has no school to record the expense in: refused, never saved against a guessed school
        $this->withoutHeader('X-School-Id');
        $count = Expense::count();
        $this->as($super)->postJson('/api/expenses', $this->body())->assertStatus(422);
        $this->assertSame($count, Expense::count());
    }

    public function test_the_report_names_the_school_of_each_vehicle(): void
    {
        $this->fill('2026-01-09', 100);

        $v = $this->as($this->owner)->getJson('/api/transport/fuel/from-expenses')->json('data.vehicles.0');

        $this->assertSame($this->school->id, $v['school_id']);
        $this->assertSame('Msingi', $v['school_name']);
    }

    // ── Litres ─────────────────────────────────────────────────

    public function test_a_new_fuel_expense_needs_its_litres_and_keeps_them(): void
    {
        $this->as($this->accountant)->postJson('/api/expenses', $this->body(['litres' => null]))
            ->assertStatus(422)->assertJsonValidationErrors('litres');
        $this->as($this->accountant)->postJson('/api/expenses', $this->body(['litres' => 0]))
            ->assertStatus(422)->assertJsonValidationErrors('litres');

        $this->as($this->accountant)->postJson('/api/expenses', $this->body(['litres' => '48.756']))
            ->assertCreated()->assertJsonPath('litres', 48.76);
    }

    public function test_other_categories_keep_no_litres(): void
    {
        $this->as($this->accountant)->postJson('/api/expenses', $this->body(['category_id' => $this->other->id, 'litres' => 30]))
            ->assertCreated()->assertJsonPath('litres', null);
    }

    public function test_an_old_fuel_expense_without_litres_can_still_be_edited_and_given_them(): void
    {
        $e = $this->fill('2026-01-09', 100, null, 'pending');

        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['description' => 'Diesel 50L'])->assertOk()->assertJsonPath('litres', null);
        $this->as($this->accountant)->putJson("/api/expenses/{$e->id}", ['litres' => 50])->assertOk()->assertJsonPath('litres', 50);
    }

    public function test_the_report_gives_litres_and_the_price_per_litre(): void
    {
        $a = $this->fill('2026-01-09', 19_660_000);   // TZS 196,600
        $a->update(['litres' => 48.76]);
        $b = $this->fill('2026-01-15', 19_853_500);   // TZS 198,535
        $b->update(['litres' => 49.24]);
        $this->fill('2026-01-19', 10_000_000);        // litres not known: counted in cost, not in litres

        $v = $this->as($this->owner)->getJson('/api/transport/fuel/from-expenses')->assertOk()->json('data.vehicles.0');

        $this->assertEquals(98.0, $v['total_litres']);
        $this->assertSame(2, $v['fills_with_litres']);
        $this->assertSame((int) round((19_660_000 + 19_853_500) / 98.0), $v['avg_price_per_litre_cents']);
        $rows = collect($v['rows'])->keyBy('date');
        $this->assertEquals(48.76, $rows['2026-01-09']['litres']);
        $this->assertSame((int) round(19_660_000 / 48.76), $rows['2026-01-09']['price_per_litre_cents']);
        $this->assertNull($rows['2026-01-19']['litres']);
        $this->assertNull($rows['2026-01-19']['price_per_litre_cents']);
    }

    public function test_litres_written_in_old_descriptions_are_copied_into_the_column(): void
    {
        $make = fn (string $desc, ?int $vehicle) => Expense::create([
            'school_id' => $this->school->id, 'category_id' => $this->fuel->id, 'amount_cents' => 100, 'description' => $desc,
            'expense_date' => '2026-01-09', 'status' => 'approved', 'vehicle_id' => $vehicle, 'recorded_by' => $this->owner->id,
        ]);
        $litre = $make('48.76 litre', $this->bus->id);
        $lita = $make('94 lita', $this->bus->id);
        $short = $make('50L', $this->bus->id);
        $comma = $make('12,5 ltr', $this->bus->id);
        $bare = $make('75', $this->bus->id);               // may not be litres: left alone
        $sentence = $make('Diesel 40 litre for trip', $this->bus->id);
        $noVehicle = $make('30 litre', null);

        $migration = require database_path('migrations/2026_12_10_100000_expenses_litres.php');
        $migration->up();

        $this->assertEquals(48.76, $litre->fresh()->litres);
        $this->assertEquals(94.0, $lita->fresh()->litres);
        $this->assertEquals(50.0, $short->fresh()->litres);
        $this->assertEquals(12.5, $comma->fresh()->litres);
        $this->assertNull($bare->fresh()->litres);
        $this->assertNull($sentence->fresh()->litres);
        $this->assertNull($noVehicle->fresh()->litres);
        $this->assertSame('48.76 litre', $litre->fresh()->description);   // descriptions untouched
    }

    public function test_plain_numbers_and_litres_inside_sentences_are_copied_when_the_price_fits(): void
    {
        $make = fn (string $desc, int $cents, ?int $category = null) => Expense::create([
            'school_id' => $this->school->id, 'category_id' => $category ?? $this->fuel->id, 'amount_cents' => $cents, 'description' => $desc,
            'expense_date' => '2026-04-22', 'status' => 'approved', 'vehicle_id' => $this->bus->id, 'recorded_by' => $this->owner->id,
        ]);
        $bare = $make('75', 30_199_300);                    // TZS 301,993 → 4,027 a litre
        $small = $make('0.65', 200_000);                    // TZS 2,000 → 3,077 a litre
        $sentence = $make('Diesel 40 litres for trip', 16_000_000);
        $noUnit = $make('Mafuta 30', 12_000_000);
        $trip = $make('Trip 2', 16_000_000);                // 80,000 a litre: not litres
        $twoNumbers = $make('2 trips 40', 16_000_000);       // which one? left alone
        $kept = $make('50', 20_000_000);
        $kept->update(['litres' => 49]);                     // already set: untouched
        $other = Expense::create(['school_id' => $this->school->id, 'category_id' => $this->other->id, 'amount_cents' => 4_000_000, 'description' => '10',
            'expense_date' => '2026-04-22', 'status' => 'approved', 'recorded_by' => $this->owner->id]);

        (require database_path('migrations/2026_12_10_110000_expenses_litres_from_plain_numbers.php'))->up();

        $this->assertEquals(75.0, $bare->fresh()->litres);
        $this->assertEquals(0.65, $small->fresh()->litres);
        $this->assertEquals(40.0, $sentence->fresh()->litres);
        $this->assertEquals(30.0, $noUnit->fresh()->litres);
        $this->assertNull($trip->fresh()->litres);
        $this->assertNull($twoNumbers->fresh()->litres);
        $this->assertEquals(49.0, $kept->fresh()->litres);
        $this->assertNull($other->fresh()->litres);
        $this->assertSame('75', $bare->fresh()->description);
    }
}
