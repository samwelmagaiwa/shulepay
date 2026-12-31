<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Identity;
use App\Models\IdentityCard;
use App\Models\IdentityEvent;
use App\Models\Student;
use App\Services\AuditLogger;
use App\Services\Identity\CardLifecycle;
use App\Services\Identity\IdentityPhoto;
use App\Services\Identity\IdentityProfile;
use App\Support\NameSearch;
use App\Support\StudentPhoto;
use App\Support\Tenant;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The identity directory, registration and dashboard. */
class IdentityController extends Controller
{
    private const BULK_LIMIT = 500;

    public function __construct(private CardLifecycle $lifecycle) {}

    /** Pupils enrolled in the chosen school who have not left (sponsored pupils included). */
    private function studentsHere(?int $classId = null): Builder
    {
        return Student::query()
            ->whereNotIn('status', IdentityProfile::LEFT)
            ->whereHas('enrollments', fn (Builder $q) => $q
                ->where('school_id', Tenant::school()->id)
                ->where('status', 'active')
                ->when($classId, fn (Builder $e) => $e->where('school_class_id', $classId)));
    }

    /** Staff of the chosen school who still work there. */
    private function staffHere(): Builder
    {
        return Employee::query()->where('school_id', Tenant::school()->id)->where('status', '!=', 'terminated');
    }

    public function dashboard(): JsonResponse
    {
        $byCategory = Identity::query()->selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category');
        $cards = fn (string $status) => IdentityCard::query()->effective($status)->count();

        return response()->json([
            'total' => (int) $byCategory->sum(),
            'by_category' => collect(Identity::CATEGORIES)->mapWithKeys(fn ($c) => [$c => (int) ($byCategory[$c] ?? 0)]),
            'cards' => collect([...IdentityCard::STATUSES, 'expired'])->mapWithKeys(fn ($s) => [$s => $cards($s)]),
            'expiring_soon' => IdentityCard::whereIn('status', IdentityCard::EXPIRABLE)
                ->whereBetween('valid_until', [now()->toDateString(), now()->addDays(30)->toDateString()])->count(),
            'recent_identities' => Identity::with([...IdentityProfile::RELATIONS, 'latestCard'])->latest()->limit(6)->get()
                ->map(fn (Identity $i) => $this->row($i)),
            'recent_activity' => IdentityEvent::with('identity.student', 'identity.employee')->latest('id')->limit(8)->get()
                ->map(fn (IdentityEvent $e) => [
                    'id' => $e->id, 'action' => $e->action, 'user' => $e->user_name, 'at' => $e->created_at,
                    'name' => $e->identity ? IdentityProfile::of($e->identity)['full_name'] : null,
                ]),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in([...Identity::CATEGORIES, 'staff'])],
            'status' => ['nullable', Rule::in([...IdentityCard::STATUSES, 'expired', 'none'])],
            'school_class_id' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|min:5|max:100',
        ]);

        $query = Identity::query()->with([...IdentityProfile::RELATIONS, 'latestCard'])->latest('id');

        if ($category = $filters['category'] ?? null) {
            $query->whereIn('category', $category === 'staff' ? Identity::STAFF_CATEGORIES : [$category]);
        }
        if ($status = $filters['status'] ?? null) {
            $status === 'none'
                ? $query->doesntHave('cards')
                : $query->whereHas('latestCard', fn (Builder $q) => $q->effective($status));
        }
        if ($class = $filters['school_class_id'] ?? null) {
            $query->whereHas('student.enrollments', fn (Builder $q) => $q
                ->where('school_id', Tenant::school()->id)->where('status', 'active')->where('school_class_id', $class));
        }
        if ($search = trim($filters['search'] ?? '')) {
            $this->search($query, $search);
        }

        $page = $query->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Identity $i) => $this->row($i)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** Students or staff who are not registered yet, with what their card would show. */
    public function candidates(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => 'required|in:student,staff', 'search' => 'nullable|string|max:100']);
        $search = trim($data['search'] ?? '');
        $student = $data['type'] === 'student';

        $query = $student
            ? $this->studentsHere()->with(['enrollments.schoolClass', 'enrollments.academicYear', 'guardians'])
                ->whereNotIn('id', Identity::whereNotNull('student_id')->select('student_id'))
            : $this->staffHere()->with('user')
                ->whereNotIn('id', Identity::whereNotNull('employee_id')->select('employee_id'));

        if ($search !== '') {
            NameSearch::apply($query, $student ? ['first_name', 'middle_name', 'last_name'] : ['full_name', 'staff_number'], $search);
        }

        return response()->json(['data' => $query->limit(20)->get()->map(function ($record) use ($student) {
            $identity = (new Identity)->forceFill([
                'school_id' => Tenant::school()->id,
                'category' => $student ? Identity::STUDENT : IdentityProfile::suggestCategory($record),
                $student ? 'student_id' : 'employee_id' => $record->id,
            ])->setRelation($student ? 'student' : 'employee', $record);

            return ['id' => $record->id, ...IdentityProfile::of($identity), 'has_photo' => $student && filled($record->photo)];
        })]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request) + $request->validate([
            'category' => ['required', Rule::in(Identity::CATEGORIES)],
            'student_id' => 'nullable|integer|required_if:category,student',
            'employee_id' => 'nullable|integer',
            'full_name' => 'nullable|string|max:160',
            'valid_until' => 'nullable|date|after:today|before:+10 years',
        ]);

        $attributes = collect($data)->except(['photo', 'valid_until'])->all();

        if ($data['category'] === Identity::STUDENT) {
            unset($attributes['employee_id'], $attributes['full_name']);
            $this->assertRegistrable($this->studentsHere()->find($data['student_id']), 'student_id', $data['student_id']);
        } elseif (! empty($data['employee_id'])) {
            unset($attributes['student_id'], $attributes['full_name']);
            $this->assertRegistrable($this->staffHere()->find($data['employee_id']), 'employee_id', $data['employee_id']);
        } else {
            abort_unless(in_array($data['category'], Identity::EXTERNAL_CATEGORIES, true) && filled($data['full_name'] ?? null), 422, __('messages.identity_staff_record_required'));
            unset($attributes['student_id'], $attributes['employee_id']);
            $attributes['number'] = $this->externalNumber();
        }

        $identity = (new Identity)->getConnection()->transaction(function () use ($request, $attributes, $data) {
            $identity = Identity::create($attributes + ['created_by' => Tenant::actorId()]);
            if ($request->hasFile('photo')) {
                $identity->update(['photo_path' => IdentityPhoto::store($request->file('photo'))]);
            }
            IdentityEvent::record('registered', $identity);
            $this->lifecycle->issue($identity, $data['valid_until'] ?? null);

            return $identity;
        });
        AuditLogger::log('identity.registered', $identity, ['category' => $identity->category]);

        return response()->json($this->detail($identity), 201);
    }

    public function show(Identity $identity): JsonResponse
    {
        return response()->json($this->detail($identity));
    }

    public function update(Request $request, Identity $identity): JsonResponse
    {
        $data = $this->validated($request) + $request->validate([
            'category' => ['sometimes', Rule::in(Identity::CATEGORIES)],
            'full_name' => 'sometimes|nullable|string|max:160',
        ]);

        // A student stays a student and staff stay staff; only outside workers have a name of their own.
        if (isset($data['category'])) {
            abort_unless(($identity->student_id !== null) === ($data['category'] === Identity::STUDENT), 422, __('messages.identity_category_fixed'));
            abort_if(! $identity->student_id && ! $identity->employee_id && ! in_array($data['category'], Identity::EXTERNAL_CATEGORIES, true), 422, __('messages.identity_category_fixed'));
        }
        if ($identity->student_id || $identity->employee_id) {
            unset($data['full_name']);
        } elseif (array_key_exists('full_name', $data) && blank($data['full_name'])) {
            unset($data['full_name']);
        }
        unset($data['photo']);

        $before = $identity->only(array_keys($data));
        if ($request->hasFile('photo')) {
            $old = $identity->photo_path;
            $data['photo_path'] = IdentityPhoto::store($request->file('photo'));
        }
        $identity->update($data);
        IdentityPhoto::delete($old ?? null);
        IdentityEvent::record('updated', $identity, note: implode(', ', array_keys($identity->getChanges())) ?: null);
        AuditLogger::log('identity.updated', $identity, ['before' => $before, 'after' => $identity->only(array_keys($before))]);

        return response()->json($this->detail($identity));
    }

    /** Registers (and drafts a card for) every unregistered student, one class, or every staff member. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:student,staff',
            'school_class_id' => 'nullable|integer',
        ]);

        if ($data['type'] === 'student') {
            $records = $this->studentsHere($data['school_class_id'] ?? null)
                ->whereNotIn('id', Identity::whereNotNull('student_id')->select('student_id'));
        } else {
            $records = $this->staffHere()
                ->whereNotIn('id', Identity::whereNotNull('employee_id')->select('employee_id'));
        }
        $remaining = (clone $records)->count();
        $created = 0;

        foreach ($records->limit(self::BULK_LIMIT)->get() as $record) {
            try {
                (new Identity)->getConnection()->transaction(function () use ($data, $record) {
                    $identity = Identity::create([
                        'category' => $data['type'] === 'student' ? Identity::STUDENT : IdentityProfile::suggestCategory($record),
                        $data['type'] === 'student' ? 'student_id' : 'employee_id' => $record->id,
                        'created_by' => Tenant::actorId(),
                    ]);
                    IdentityEvent::record('registered', $identity);
                    $this->lifecycle->issue($identity);
                });
                $created++;
            } catch (DomainException) {
                continue;
            }
        }
        AuditLogger::log('identity.bulk_registered', null, ['type' => $data['type'], 'created' => $created]);

        return response()->json(['created' => $created, 'remaining' => $remaining - $created]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'designation' => 'nullable|string|max:100',
            'unit' => 'nullable|string|max:100',
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'house' => 'nullable|string|max:40',
            'emergency_name' => 'nullable|string|max:120',
            'emergency_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()\-]{7,20}$/'],
            'photo' => StudentPhoto::RULE,
        ], StudentPhoto::messages());
    }

    /** The record must exist in this school and not be registered yet. */
    private function assertRegistrable(Student|Employee|null $record, string $column, int|string $id): void
    {
        abort_unless($record !== null, 422, __('messages.identity_record_not_found'));
        abort_if(Identity::where($column, $id)->exists(), 422, __('messages.identity_already_registered'));
    }

    private function externalNumber(): string
    {
        do {
            $number = 'EXT-'.random_int(100000, 999999);
        } while (Identity::allSchools()->where('number', $number)->exists());

        return $number;
    }

    private function search(Builder $query, string $search): void
    {
        $query->where(function (Builder $q) use ($search) {
            $q->whereHas('student', fn ($s) => NameSearch::apply($s, ['first_name', 'middle_name', 'last_name'], $search))
                ->orWhereHas('student.enrollments', fn ($e) => NameSearch::apply($e, ['admission_number'], $search))
                ->orWhereHas('employee', fn ($e) => NameSearch::apply($e, ['full_name', 'staff_number'], $search))
                ->orWhere(fn ($own) => NameSearch::apply($own, ['full_name', 'number'], $search))
                ->orWhereHas('cards', fn ($c) => NameSearch::apply($c, ['serial_number'], $search));
        });
    }

    private function row(Identity $identity): array
    {
        $profile = IdentityProfile::of($identity);

        return [
            'id' => $identity->id,
            'category' => $identity->category,
            'full_name' => $profile['full_name'],
            'number' => $profile['number'],
            'designation' => $profile['designation'],
            'unit' => $profile['unit'],
            'holder_active' => $profile['holder_active'],
            'has_photo' => filled(IdentityProfile::photo($identity)[1]),
            'created_at' => $identity->created_at,
            'card' => $identity->latestCard,
        ];
    }

    private function detail(Identity $identity): array
    {
        $identity->load([...IdentityProfile::RELATIONS, 'latestCard']);

        return [
            ...$this->row($identity),
            'profile' => IdentityProfile::of($identity),
            'photo' => IdentityPhoto::dataUri(...IdentityProfile::photo($identity)),
            'linked' => $identity->student_id ? 'student' : ($identity->employee_id ? 'employee' : null),
            'fields' => $identity->only(['designation', 'unit', 'house', 'blood_group', 'emergency_name', 'emergency_phone', 'full_name']),
            'cards' => $identity->cards()->latest('id')->get(),
            'events' => IdentityEvent::where('identity_id', $identity->id)->latest('id')->limit(50)->get(),
        ];
    }
}
