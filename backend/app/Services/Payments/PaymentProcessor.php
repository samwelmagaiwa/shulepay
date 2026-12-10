<?php

namespace App\Services\Payments;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Sms\SmsService;
use App\Services\Sms\SmsTemplates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PaymentProcessor
{
    public function __construct(
        private ReceiptService $receiptService,
        private SmsService $smsService
    ) {}

    /**
     * Record a fee payment against an invoice.
     *
     * The invoice row is locked for the whole transaction, so two cashiers paying the same invoice at once are
     * handled one after the other: the second sees the balance the first one left and cannot take it below zero.
     * The guardians' SMS goes out only after the payment is committed, so nobody is told about a payment that was
     * rolled back, and the network call does not hold the lock.
     *
     * @throws ValidationException when the amount is more than the balance still due
     */
    public function record(Invoice $invoice, array $data): Payment
    {
        $payment = DB::transaction(function () use ($invoice, $data) {
            $locked = self::lock($invoice);

            $due = $locked->balanceDueCents();
            if ((int) $data['amount_cents'] > $due) {
                throw ValidationException::withMessages(['amount_cents' => __('messages.payment_exceeds_balance', ['balance' => number_format(intdiv($due, 100))])]);
            }

            $receipt = $this->receiptService->issue($invoice->student_id);

            $payment = Payment::withoutGlobalScope('school')->create([
                'invoice_id' => $invoice->id,
                'student_id' => $invoice->student_id,
                'school_id' => $invoice->school_id,
                'receipt_id' => $receipt->id,
                'amount_cents' => $data['amount_cents'],
                'method' => $data['method'],
                'reference_number' => $data['reference_number'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
                'recorded_by' => auth()->id(),
                'notes' => $data['notes'] ?? null,
            ]);

            $locked->syncStatus();

            AuditLog::record('payment_recorded', $payment, [], $payment->toArray());

            return $payment;
        }, 3);   // MySQL may still pick a deadlock victim (e.g. two payments creating a new year's counter): retry it

        $payment->load(['receipt', 'invoice.student']);
        try {
            $this->smsService->notifyGuardians($payment->invoice->student, SmsTemplates::paymentConfirmed($payment));
        } catch (\Throwable $e) {
            // The payment is saved; a failed text must not undo it or hide it from the cashier.
            Log::warning('[PaymentProcessor] Payment SMS failed: '.$e->getMessage());
        }

        return $payment;
    }

    /**
     * The invoice, re-read and locked for the rest of the current transaction (school scope aside: the caller has
     * already found it through that scope). Its payments are summed fresh, not from a relation loaded earlier.
     */
    public static function lock(Invoice $invoice): Invoice
    {
        return $invoice->newQueryWithoutScopes()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
    }
}
