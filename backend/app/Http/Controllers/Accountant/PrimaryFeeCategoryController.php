<?php

namespace App\Http\Controllers\Accountant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PrimaryFeeCategory;
use App\Support\SchoolScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class PrimaryFeeCategoryController extends Controller
{
    /**
     * The 4 fixed categories every school configures amounts for — this list
     * (not the DB) is the source of truth for which categories exist, since
     * new schools have no rows yet and still need to see all 4 to fill in.
     */
    private const CATEGORIES = ['day_transport_food', 'hostel', 'day_food_only', 'day_none'];

    /**
     * The two class tiers the school prices separately. Order matters here —
     * it's the order both the admin page and the registration form render.
     */
    private const TIERS = ['std_4_6', 'std_1_3'];

    /** TZS 100,000,000 — far above any fee, and a typo guard (an extra zero or two) rather than a business rule. */
    private const MAX_AMOUNT_CENTS = 10_000_000_000;

    /** How long a password check keeps the fees open for one save. */
    public const UNLOCK_MINUTES = 10;

    public function index(Request $request): JsonResponse
    {
        $schoolId = $this->activeSchoolId($request);

        $existing = PrimaryFeeCategory::allSchools()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->get()
            ->groupBy('class_tier');

        $tiers = [];
        foreach (self::TIERS as $tier) {
            $existingForTier = ($existing[$tier] ?? collect())->keyBy('category');
            $tiers[$tier] = array_map(fn ($category) => [
                'category' => $category,
                'amount_cents' => $existingForTier[$category]->amount_cents
                    ?? PrimaryFeeCategory::DEFAULT_AMOUNTS_CENTS[$tier][$category],
            ], self::CATEGORIES);
        }

        return response()->json(['tiers' => $tiers]);
    }

    /**
     * Open the fees for editing: the signed-in user re-enters their own password and confirms the change.
     * The check happens here, on the server, and grants one save for this school for a few minutes; the page's
     * lock is only the way to ask for it. Without a grant, update() refuses.
     */
    public function unlock(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => __('messages.fees_confirm_required')]);

        $user = $request->user();
        $schoolId = $this->activeSchoolId($request);
        abort_if(! $schoolId, 422, __('No active school selected.'));

        $throttle = 'fees-unlock:'.$user->id;
        if (RateLimiter::tooManyAttempts($throttle, 5)) {
            return response()->json([
                'message' => __('Too many attempts. Wait :seconds seconds.', ['seconds' => RateLimiter::availableIn($throttle)]),
            ], 429);
        }

        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            RateLimiter::hit($throttle, 60);
            AuditLog::record('primary_fees.unlock_failed', null, [], ['school_id' => $schoolId]);

            return response()->json(['message' => __('The password is incorrect.')], 422);
        }

        RateLimiter::clear($throttle);
        Cache::put($this->grantKey($user->id, $schoolId), true, now()->addMinutes(self::UNLOCK_MINUTES));
        AuditLog::record('primary_fees.unlocked', null, [], ['school_id' => $schoolId]);

        return response()->json(['unlocked_until' => now()->addMinutes(self::UNLOCK_MINUTES)->toIso8601String()]);
    }

    /** Close the fees again without saving. */
    public function lock(Request $request): JsonResponse
    {
        $schoolId = $this->activeSchoolId($request);
        if ($schoolId) {
            Cache::forget($this->grantKey($request->user()->id, $schoolId));
        }

        return response()->json(['locked' => true]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $schoolId = $this->activeSchoolId($request);
        abort_if(! $schoolId, 422, __('No active school selected.'));

        // Changing a fee needs the user's password first (see unlock()); the grant is for one save.
        if (! Cache::get($this->grantKey($user->id, $schoolId))) {
            return response()->json(['message' => __('messages.fees_locked'), 'locked' => true], 423);
        }

        $data = $request->validate([
            // only the two known tiers; an unknown key used to be skipped silently
            'tiers' => 'required|array:'.implode(',', self::TIERS),
            'tiers.*' => 'array',
            'tiers.*.*.category' => ['required', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'tiers.*.*.amount_cents' => 'required|integer|min:0|max:'.self::MAX_AMOUNT_CENTS,
        ]);

        $before = $this->amountsOf($schoolId);

        DB::transaction(function () use ($data, $schoolId) {
            foreach ($data['tiers'] as $tier => $rows) {
                foreach ($rows as $row) {
                    PrimaryFeeCategory::allSchools()->updateOrCreate(
                        ['school_id' => $schoolId, 'class_tier' => $tier, 'category' => $row['category']],
                        ['amount_cents' => $row['amount_cents']]
                    );
                }
            }
        });

        // One password check, one save: the next change asks again.
        Cache::forget($this->grantKey($user->id, $schoolId));

        $after = $this->amountsOf($schoolId);
        $changed = array_keys(array_filter($after, fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
        AuditLog::record('primary_fees.updated', null,
            array_intersect_key($before, array_flip($changed)),
            ['school_id' => $schoolId] + array_intersect_key($after, array_flip($changed)));

        return $this->index($request);
    }

    private function grantKey(int $userId, int $schoolId): string
    {
        return "primary-fees-unlock:{$userId}:{$schoolId}";
    }

    /** @return array<string, int> "tier.category" => cents, for the audit trail */
    private function amountsOf(int $schoolId): array
    {
        return PrimaryFeeCategory::allSchools()->where('school_id', $schoolId)->get()
            ->mapWithKeys(fn ($r) => ["{$r->class_tier}.{$r->category}" => (int) $r->amount_cents])->all();
    }

    private function activeSchoolId(Request $request): ?int
    {
        if ($request->filled('school_id')) {
            // A school chosen in the request must be one this user works in; it used to be taken on trust, so
            // any signed-in finance user could read or change another school's fees by naming its id.
            $requested = $request->integer('school_id');
            SchoolScope::authorize($request->user(), $requested);

            return $requested;
        }

        return app()->bound('active_school') ? app('active_school')?->id : null;
    }
}
