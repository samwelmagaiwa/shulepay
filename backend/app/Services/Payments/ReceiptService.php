<?php

namespace App\Services\Payments;

use App\Models\Receipt;
use Illuminate\Support\Facades\DB;

class ReceiptService
{
    /**
     * Issue the next receipt (RCP-<year>-<000001>).
     *
     * The number comes from a counter row that is locked until the surrounding transaction ends, so concurrent
     * payments queue for it rather than reading the same "highest number so far" and colliding on the unique index.
     * The highest receipt already on file is still read under that lock, so receipts written by older code or by
     * hand never get their number reused.
     */
    public function issue(int $studentId): Receipt
    {
        return DB::transaction(function () use ($studentId) {
            $year = now()->format('Y');

            return Receipt::create([
                'receipt_number' => sprintf('RCP-%s-%06d', $year, $this->nextSequence($year)),
                'student_id' => $studentId,
                'issued_at' => now(),
            ]);
        });
    }

    private function nextSequence(string $year): int
    {
        $name = "receipt:{$year}";
        $now = now();

        // Lock the counter straight away. It is created only the first time a year is used: creating it on every
        // call (insert-or-ignore) would take a shared lock first, and two payments each holding that shared lock
        // while waiting for the exclusive one deadlock in MySQL.
        $counter = DB::table('number_sequences')->where('name', $name)->lockForUpdate()->value('last_value');
        if ($counter === null) {
            DB::table('number_sequences')->insertOrIgnore(['name' => $name, 'last_value' => 0, 'created_at' => $now, 'updated_at' => $now]);
            $counter = DB::table('number_sequences')->where('name', $name)->lockForUpdate()->value('last_value');
        }
        $counter = (int) $counter;

        $highest = Receipt::where('receipt_number', 'like', "RCP-{$year}-%")->max('receipt_number');
        $onFile = $highest ? (int) substr($highest, strlen("RCP-{$year}-")) : 0;

        $next = max($counter, $onFile) + 1;
        DB::table('number_sequences')->where('name', $name)->update(['last_value' => $next, 'updated_at' => $now]);

        return $next;
    }
}
