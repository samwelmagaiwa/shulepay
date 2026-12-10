<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A fuel expense records how many litres were bought, in a column of its own, instead of in the description
 * ("48.76 litre"). The Expenses list shows it as a column and the Transport > Fuel tab uses it for litres and the
 * price per litre.
 *
 * Fuel expenses already recorded with the litres written in the description ("48.76 litre", "94 lita", "50L") get
 * the number copied into the new column. Only a description that is a number followed by a litre unit is read;
 * a bare number ("75") is left alone because it may not be litres. Descriptions are not changed.
 */
return new class extends Migration
{
    private const PATTERN = '/^\s*(\d+(?:[.,]\d+)?)\s*(l|lt|ltr|ltrs|litre|litres|liter|liters|lita)\.?\s*$/iu';

    public function up(): void
    {
        if (! Schema::hasColumn('expenses', 'litres')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->decimal('litres', 10, 2)->nullable();
            });
        }

        DB::table('expenses')
            ->whereNotNull('vehicle_id')
            ->whereNull('litres')
            ->select(['id', 'description'])
            ->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    if (preg_match(self::PATTERN, (string) $row->description, $m) !== 1) {
                        continue;
                    }
                    $litres = (float) str_replace(',', '.', $m[1]);
                    if ($litres > 0 && $litres < 100000) {
                        DB::table('expenses')->where('id', $row->id)->update(['litres' => round($litres, 2)]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('expenses', 'litres')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->dropColumn('litres');
            });
        }
    }
};
