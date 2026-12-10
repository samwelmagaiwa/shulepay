<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\Payments\ReceiptService;
use App\Services\Sms\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Fee payments stay correct when cashiers work at the same time: no payment beyond the balance due, receipt numbers
 * from a locked counter, and the guardians' SMS only after the payment is committed.
 */
class PaymentSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;

    private Student $student;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'accountant', 'guard_name' => 'web']);

        $school = School::create(['name' => 'Test School', 'code' => 'MSG-01', 'slug' => 'test-school', 'level' => 'primary', 'is_active' => true]);
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Darasa la 1', 'sort_order' => 1]);
        $year = AcademicYear::create(['school_id' => $school->id, 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => 'Muhula 1', 'number' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-04-30', 'is_current' => true]);
        $this->student = Student::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'admission_number' => 'M-001', 'first_name' => 'Test', 'last_name' => 'Student', 'status' => 'active', 'admission_date' => '2026-01-15']);

        $this->accountant = User::factory()->create(['school_id' => $school->id]);
        $this->accountant->assignRole('accountant');

        // TZS 1,000 total, TZS 100 arrears, TZS 50 discount → TZS 1,050 due.
        $this->invoice = Invoice::create(['school_id' => $school->id, 'student_id' => $this->student->id, 'term_id' => $term->id, 'academic_year_id' => $year->id, 'invoice_number' => 'INV-0001', 'total_amount_cents' => 100000, 'discount_cents' => 5000, 'arrears_cents' => 10000, 'status' => 'unpaid', 'generated_at' => now(), 'generated_by' => $this->accountant->id]);
    }

    private function pay(int $cents)
    {
        return $this->actingAs($this->accountant, 'sanctum')->postJson('/api/payments', ['invoice_id' => $this->invoice->id, 'amount_cents' => $cents, 'method' => 'cash']);
    }

    private function quietSms(): void
    {
        $this->mock(SmsService::class, fn ($m) => $m->shouldReceive('notifyGuardians')->andReturnNull());
    }

    // ── balance ────────────────────────────────────────────────

    public function test_a_payment_above_the_balance_due_is_refused_and_leaves_nothing_behind(): void
    {
        $this->quietSms();

        $this->pay(105001)->assertStatus(422)->assertJsonValidationErrors('amount_cents');

        $this->assertSame(0, Payment::count());
        $this->assertSame(0, Receipt::count());
        $this->assertSame('unpaid', $this->invoice->fresh()->status->value);
    }

    public function test_the_exact_balance_is_accepted_and_nothing_more_after_it(): void
    {
        $this->quietSms();

        $this->pay(60000)->assertCreated();
        $this->pay(45001)->assertStatus(422);            // TZS 450 left, not 450.01
        $this->pay(45000)->assertCreated();
        $this->assertSame('paid', $this->invoice->fresh()->status->value);

        $this->pay(1)->assertStatus(422);
        $this->assertSame(105000, $this->invoice->fresh()->paidCents());
    }

    public function test_a_corrected_amount_may_use_its_own_share_plus_the_balance_only(): void
    {
        $this->quietSms();
        $id = $this->pay(60000)->assertCreated()->json('data.id') ?? Payment::latest('id')->value('id');
        $this->pay(30000)->assertCreated();               // TZS 150 left

        // 600 own + 150 left = 750 at most.
        $this->putJson("/api/payments/{$id}", ['amount_cents' => 75001])->assertStatus(422)->assertJsonValidationErrors('amount_cents');
        $this->assertSame(60000, Payment::find($id)->amount_cents->cents());

        $this->putJson("/api/payments/{$id}", ['amount_cents' => 75000])->assertOk();
        $this->assertSame('paid', $this->invoice->fresh()->status->value);

        $this->putJson("/api/payments/{$id}", ['amount_cents' => 10000])->assertOk();   // lowering is always fine
        $this->assertSame('partial', $this->invoice->fresh()->status->value);
    }

    // ── receipt numbers ────────────────────────────────────────

    public function test_receipt_numbers_follow_each_other_from_the_counter(): void
    {
        $year = now()->format('Y');
        $service = app(ReceiptService::class);

        $this->assertSame("RCP-{$year}-000001", $service->issue($this->student->id)->receipt_number);
        $this->assertSame("RCP-{$year}-000002", $service->issue($this->student->id)->receipt_number);
        $this->assertSame(2, (int) DB::table('number_sequences')->where('name', "receipt:{$year}")->value('last_value'));
    }

    public function test_numbering_never_reuses_a_receipt_already_on_file_or_goes_back_behind_the_counter(): void
    {
        $year = now()->format('Y');
        $service = app(ReceiptService::class);

        // Receipts written before the counter existed.
        Receipt::create(['receipt_number' => "RCP-{$year}-000041", 'student_id' => $this->student->id, 'issued_at' => now()]);
        $this->assertSame("RCP-{$year}-000042", $service->issue($this->student->id)->receipt_number);

        // A counter ahead of the receipts on file (a receipt rolled back with its payment) is not wound back.
        DB::table('number_sequences')->where('name', "receipt:{$year}")->update(['last_value' => 50]);
        $this->assertSame("RCP-{$year}-000051", $service->issue($this->student->id)->receipt_number);

        // Other years keep their own counter.
        $this->assertSame(0, Receipt::where('receipt_number', 'like', 'RCP-1999-%')->count());
    }

    // ── SMS ────────────────────────────────────────────────────

    public function test_the_guardians_sms_goes_out_only_after_the_payment_is_committed(): void
    {
        $baseline = DB::transactionLevel();   // the test's own wrapping transaction
        $levelDuringSms = null;
        // A plain closure (not fn) so the reference reaches the inner callback.
        $this->mock(SmsService::class, function ($m) use (&$levelDuringSms) {
            $m->shouldReceive('notifyGuardians')->once()->andReturnUsing(function () use (&$levelDuringSms) {
                $levelDuringSms = DB::transactionLevel();
            });
        });

        $this->pay(50000)->assertCreated();

        $this->assertSame($baseline, $levelDuringSms);
    }

    public function test_a_refused_payment_sends_no_sms(): void
    {
        $this->mock(SmsService::class, fn ($m) => $m->shouldNotReceive('notifyGuardians'));

        $this->pay(999999)->assertStatus(422);
    }

    public function test_a_failing_sms_does_not_undo_the_payment(): void
    {
        $this->mock(SmsService::class, fn ($m) => $m->shouldReceive('notifyGuardians')->andThrow(new \RuntimeException('gateway down')));

        $this->pay(50000)->assertCreated();

        $this->assertSame(1, Payment::count());
        $this->assertSame('partial', $this->invoice->fresh()->status->value);
    }

    // ── nothing leaves the server while SMS is off ─────────────

    private function withGuardian(): void
    {
        $g = Guardian::create(['first_name' => 'Neema', 'last_name' => 'Hassan', 'phone' => '0712000000']);
        $g->students()->attach($this->student->id, ['relation' => 'mother', 'is_primary' => true]);
    }

    /** @return array<string, array{string}> */
    public static function drivers(): array
    {
        return ['kilakona' => ['kilakona'], 'beem' => ['beem']];
    }

    /** @dataProvider drivers */
    public function test_a_payment_sends_nothing_out_while_sms_is_off_even_with_keys_set(string $driver): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config(['sms.driver' => $driver, 'sms.enabled' => false,
            'sms.kilakona.api_key' => 'k', 'sms.kilakona.secret_key' => 's',
            'sms.beem.api_key' => 'k', 'sms.beem.secret_key' => 's']);
        $this->withGuardian();

        $this->pay(50000)->assertCreated();

        Http::assertNothingSent();
        $this->assertSame(1, Payment::count());
    }

    /** @dataProvider drivers */
    public function test_a_payment_sends_nothing_out_without_keys_even_when_sms_is_on(string $driver): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config(['sms.driver' => $driver, 'sms.enabled' => true,
            'sms.kilakona.api_key' => '', 'sms.kilakona.secret_key' => '',
            'sms.beem.api_key' => '', 'sms.beem.secret_key' => '']);
        $this->withGuardian();

        $this->pay(50000)->assertCreated();

        Http::assertNothingSent();
    }

    /** The control for the two tests above: switched on with keys, the receipt SMS does reach the gateway. */
    public function test_with_sms_on_and_keys_set_the_receipt_sms_reaches_the_gateway(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['status' => 'success'], 200)]);
        config(['sms.driver' => 'kilakona', 'sms.enabled' => true, 'sms.kilakona.api_key' => 'k', 'sms.kilakona.secret_key' => 's']);
        $this->withGuardian();

        $this->pay(50000)->assertCreated();

        Http::assertSentCount(1);
    }
}
