<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Second pass of copying litres out of fuel expense descriptions into the litres column.
 *
 * The first pass read only "48.76 litre"-style descriptions. Fuel expenses were also recorded with the litres as a
 * bare number ("75", "0.65") or inside a sentence ("Diesel 40 litres for trip"). Those are read here too, but a number
 * is taken as litres only when it gives a believable price per litre (TZS 1,500 – 10,000), so a description such as
 * "Trip 2" is not mistaken for 2 litres. Descriptions are not changed; rows that already have litres are left alone.
 */
return new class extends Migration
{
    private const MIN_PRICE = 1500;

    private const MAX_PRICE = 10000;

    private const UNIT = '(?:l|lt|lts|ltr|ltrs|litre|litres|liter|liters|lita)\b';

    public function up(): void
    {
        $fuelIds = DB::table('expense_categories')->get(['id', 'name'])
            ->filter(fn ($c) => preg_match('/\b(fuel|fuels|mafuta)\b/iu', (string) $c->name) === 1)
            ->pluck('id')->all();
        if ($fuelIds === []) {
            return;
        }

        DB::table('expenses')
            ->whereIn('category_id', $fuelIds)
            ->whereNull('litres')
            ->select(['id', 'description', 'amount_cents'])
            ->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $litres = $this->litresFrom((string) $row->description, (int) $row->amount_cents);
                    if ($litres !== null) {
                        DB::table('expenses')->where('id', $row->id)->update(['litres' => $litres]);
                    }
                }
            });
    }

    /** The litres a description names, or null when it names none that fit the amount paid. */
    private function litresFrom(string $description, int $amountCents): ?float
    {
        $text = trim($description);
        $candidates = [];

        // A number with a litre unit after it: "40 litres", "40L", "40.5 ltr".
        if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*'.self::UNIT.'/iu', $text, $m)) {
            $candidates = $m[1];
        } elseif (preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*$/u', $text, $m)) {
            // The description is just a number: "75", "0.65".
            $candidates = [$m[1]];
        } elseif (preg_match_all('/\d+(?:[.,]\d+)?/u', $text, $m) && count($m[0]) === 1) {
            // One number inside a sentence with no unit: "Diesel 40", "Mafuta 30".
            $candidates = $m[0];
        }

        if (count($candidates) !== 1) {
            return null;
        }
        $litres = round((float) str_replace(',', '.', $candidates[0]), 2);
        if ($litres <= 0 || $amountCents <= 0) {
            return null;
        }
        $pricePerLitre = $amountCents / 100 / $litres;

        return $pricePerLitre >= self::MIN_PRICE && $pricePerLitre <= self::MAX_PRICE ? $litres : null;
    }

    public function down(): void
    {
        // Litres copied here cannot be told apart from litres typed in later, so nothing is undone.
    }
};
