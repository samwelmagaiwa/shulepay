<?php

namespace App\Services\Transport;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Vehicle;
use App\Support\Tenant;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Fuel spending recorded as expenses.
 *
 * A category counts as "fuel" by its name (Fuel, Fuels, Mafuta), because categories are free text. An expense in
 * such a category must name the vehicle that took the fuel; the Fuel tab then reads those expenses back, per plate
 * number, so a refuel is recorded once (as an expense) and shows up in both places.
 */
class FuelExpenseService
{
    private const NAME_PATTERN = '/\b(fuel|fuels|mafuta)\b/iu';

    public static function isFuelName(?string $name): bool
    {
        return $name !== null && preg_match(self::NAME_PATTERN, $name) === 1;
    }

    public function isFuelCategory(?int $categoryId): bool
    {
        return $categoryId !== null
            && self::isFuelName(ExpenseCategory::whereKey($categoryId)->value('name'));
    }

    /** @return list<int> ids of this school's fuel categories */
    public function fuelCategoryIds(): array
    {
        return ExpenseCategory::query()->get(['id', 'name'])
            ->filter(fn (ExpenseCategory $c) => self::isFuelName($c->name))
            ->pluck('id')->all();
    }

    /**
     * Settle the vehicle of an expense that is being written.
     *
     * A fuel expense must carry a vehicle of the SAME school as the expense; any other expense carries none. `$data`
     * holds what the request changes; the current category and vehicle fill in what it leaves out (an edit of the
     * amount alone). `$schoolId` is the school of an existing expense; a new one takes the active school.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> `$data` with `vehicle_id` settled
     *
     * @throws ValidationException
     */
    public function settle(array $data, ?int $currentCategoryId = null, ?int $currentVehicleId = null, ?int $schoolId = null, mixed $currentLitres = null): array
    {
        $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : $currentCategoryId;

        if (! $this->isFuelCategory($categoryId)) {
            $data['vehicle_id'] = null;
            $data['litres'] = null;

            return $data;
        }

        $schoolId ??= Tenant::school()?->id;
        // "All schools" has no school for the expense to belong to, so no vehicle can be matched to it.
        if ($schoolId === null) {
            throw ValidationException::withMessages(['vehicle_id' => __('messages.expense_school_required')]);
        }

        $vehicleId = array_key_exists('vehicle_id', $data) ? $data['vehicle_id'] : $currentVehicleId;

        if (empty($vehicleId)) {
            throw ValidationException::withMessages(['vehicle_id' => __('messages.expense_vehicle_required')]);
        }
        if (! Vehicle::whereKey($vehicleId)->where('school_id', $schoolId)->exists()) {
            throw ValidationException::withMessages(['vehicle_id' => __('messages.expense_vehicle_invalid')]);
        }
        $data['vehicle_id'] = (int) $vehicleId;

        // Litres bought: required on a new fuel expense and when an expense becomes one. Fuel expenses recorded
        // before the column existed may stay without it until somebody fills it in.
        $becomesFuel = $currentCategoryId === null || ! $this->isFuelCategory($currentCategoryId);
        $litres = array_key_exists('litres', $data) ? $data['litres'] : $currentLitres;
        if ($becomesFuel && ($litres === null || $litres === '')) {
            throw ValidationException::withMessages(['litres' => __('messages.expense_litres_required')]);
        }
        if (array_key_exists('litres', $data)) {
            $data['litres'] = $data['litres'] === null || $data['litres'] === '' ? null : round((float) $data['litres'], 2);
        }

        return $data;
    }

    /**
     * Fuel bought per vehicle, from the approved fuel expenses: the date of each fill, what it cost and how many
     * days passed since the fill before it. Pending and rejected expenses are not spending yet, so they are
     * left out (pending ones are only counted).
     *
     * @return array{vehicles: list<array<string, mixed>>, unassigned: array{count: int, cost_cents: int}, pending_count: int, total: array{fills: int, cost_cents: int, litres: float}}
     */
    public function report(?string $from = null, ?string $to = null, ?int $vehicleId = null, ?CarbonInterface $today = null): array
    {
        $today ??= now();
        $categoryIds = $this->fuelCategoryIds();

        $fuel = fn () => Expense::query()->whereIn('category_id', $categoryIds);
        $inRange = fn ($q) => $q
            ->when($from, fn ($w) => $w->whereDate('expense_date', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('expense_date', '<=', $to));

        if ($categoryIds === []) {
            return ['vehicles' => [], 'unassigned' => ['count' => 0, 'cost_cents' => 0], 'pending_count' => 0, 'total' => ['fills' => 0, 'cost_cents' => 0, 'litres' => 0]];
        }

        // The whole history of each vehicle is read so the first fill of the period still knows how long the
        // one before it lasted; the period only cuts what is shown.
        $approved = $fuel()->where('status', 'approved')->whereNotNull('vehicle_id')
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->with('recorder:id,name')
            ->orderBy('expense_date')->orderBy('id')->get();

        $vehicles = Vehicle::query()->with('school:id,name')->whereIn('id', $approved->pluck('vehicle_id')->unique())->get()->keyBy('id');

        $perVehicle = $approved->groupBy('vehicle_id')->map(function (Collection $fills, $id) use ($vehicles, $from, $to, $today) {
            return $this->vehicleRow($vehicles->get($id), $fills, $from, $to, $today);
        })->filter(fn (array $row) => $row['fills'] > 0)
            ->sortBy('plate_number')->values();

        $unassigned = $inRange($fuel()->where('status', 'approved')->whereNull('vehicle_id'));

        return [
            'vehicles' => $perVehicle->all(),
            'unassigned' => ['count' => (clone $unassigned)->count(), 'cost_cents' => (int) (clone $unassigned)->sum('amount_cents')],
            'pending_count' => $inRange($fuel()->where('status', 'pending'))->count(),
            'total' => [
                'fills' => (int) $perVehicle->sum('fills'),
                'cost_cents' => (int) $perVehicle->sum('total_cents'),
                'litres' => round((float) $perVehicle->sum(fn ($v) => $v['total_litres'] ?? 0), 2),
            ],
        ];
    }

    /**
     * @param  Collection<int, Expense>  $fills  one vehicle's approved fuel expenses, oldest first
     * @return array<string, mixed>
     */
    private function vehicleRow(?Vehicle $vehicle, Collection $fills, ?string $from, ?string $to, CarbonInterface $today): array
    {
        $previous = null;
        $rows = $fills->map(function (Expense $e) use (&$previous) {
            $days = $previous ? (int) abs($previous->diffInDays($e->expense_date)) : null;
            $previous = $e->expense_date;

            return [
                'expense_id' => $e->id,
                'date' => $e->expense_date->toDateString(),
                'amount_cents' => (int) $e->getRawOriginal('amount_cents'),
                'litres' => $e->litres !== null ? (float) $e->litres : null,
                'price_per_litre_cents' => $e->litres !== null && (float) $e->litres > 0
                    ? (int) round(((int) $e->getRawOriginal('amount_cents')) / (float) $e->litres)
                    : null,
                'days_since_previous' => $days,
                'description' => $e->description,
                'recorded_by' => $e->recorder?->name,
                'source' => 'expenses',
            ];
        })->filter(fn (array $r) => (! $from || $r['date'] >= $from) && (! $to || $r['date'] <= $to))->values();

        $total = (int) $rows->sum('amount_cents');
        // Litres and the average price per litre come only from fills whose litres are known.
        $withLitres = $rows->filter(fn (array $r) => $r['litres'] !== null && $r['litres'] > 0);
        $litres = round((float) $withLitres->sum('litres'), 2);
        $gaps = $rows->pluck('days_since_previous')->filter(fn ($d) => $d !== null);
        $first = $rows->first();
        $last = $rows->last();
        $span = $first && $last ? (int) abs(Carbon::parse($first['date'])->diffInDays(Carbon::parse($last['date']))) : 0;

        return [
            'vehicle_id' => $vehicle?->id,
            'plate_number' => $vehicle?->plate_number ?? '—',
            'school_id' => $vehicle?->school_id,
            'school_name' => $vehicle?->school?->name,
            'vehicle_name' => trim(($vehicle?->make ?? '').' '.($vehicle?->model ?? '')),
            'fills' => $rows->count(),
            'total_cents' => $total,
            'total_litres' => $withLitres->isNotEmpty() ? $litres : null,
            'fills_with_litres' => $withLitres->count(),
            'avg_price_per_litre_cents' => $litres > 0 ? (int) round($withLitres->sum('amount_cents') / $litres) : null,
            'first_date' => $first['date'] ?? null,
            'last_date' => $last['date'] ?? null,
            'avg_days_between' => $gaps->isNotEmpty() ? round($gaps->avg(), 1) : null,
            // Fuel used up between the first and the last fill: every fill but the last, over the days between them.
            'cost_per_day_cents' => $span > 0 ? (int) round(($total - $last['amount_cents']) / $span) : null,
            'days_since_last' => $last ? (int) abs(Carbon::parse($last['date'])->diffInDays($today->copy()->startOfDay())) : null,
            'rows' => $rows->reverse()->values()->all(),
        ];
    }
}
