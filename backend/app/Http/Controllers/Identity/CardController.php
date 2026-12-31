<?php

namespace App\Http\Controllers\Identity;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Identity;
use App\Models\IdentityCard;
use App\Models\SchoolNotification;
use App\Models\Student;
use App\Services\AuditLogger;
use App\Services\Identity\CardLifecycle;
use App\Services\Identity\IdentityPhoto;
use App\Services\Identity\IdentityProfile;
use App\Support\SchoolLetterhead;
use App\Support\Tenant;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/** Card state changes, single or in bulk, and the data needed to draw a card. */
class CardController extends Controller
{
    private const MAX_IDS = 200;

    /** Actions that must say why. */
    private const NEEDS_REASON = ['reject', 'suspend', 'revoke', 'lost'];

    public function __construct(private CardLifecycle $lifecycle) {}

    /** POST identity/cards/{action} and identity/approvals/{action} — the route list limits which actions and roles reach here. */
    public function act(Request $request, string $action): JsonResponse
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:'.self::MAX_IDS,
            'ids.*' => 'integer|distinct',
            'note' => (in_array($action, self::NEEDS_REASON, true) ? 'required' : 'nullable').'|string|max:255',
        ]);

        $done = [];
        $skipped = [];
        foreach ($this->cards($data['ids']) as $card) {
            try {
                $done[] = $this->lifecycle->apply($card, $action, $data['note'] ?? null)->id;
            } catch (DomainException $e) {
                $skipped[] = ['id' => $card->id, 'name' => IdentityProfile::of($card->identity)['full_name'], 'reason' => $e->getMessage()];
            }
        }
        AuditLogger::log("identity.card_{$action}", null, ['cards' => $done]);
        if ($done !== []) {
            $this->announce($action, count($done));
        }

        return response()->json(['done' => $done, 'skipped' => $skipped]);
    }

    /** Tells the head of school there are cards to sign, and the academic office that they have been signed. */
    private function announce(string $action, int $count): void
    {
        [$type, $title, $body, $roles] = match ($action) {
            'submit' => ['identity_pending', __('messages.identity_pending_title'), __('messages.identity_pending_body', ['count' => $count]), UserRole::schoolHeads()],
            'approve' => ['identity_approved', __('messages.identity_approved_title'), __('messages.identity_approved_body', ['count' => $count]), UserRole::academicCoordinators()],
            default => [null, null, null, []],
        };
        try {
            foreach ($roles as $role) {
                SchoolNotification::create([
                    'school_id' => Tenant::school()?->id,
                    'type' => $type,
                    'title' => $title,
                    'body' => $body,
                    'data' => [],
                    'recipient_role' => $role,
                    'is_read' => false,
                ]);
            }
        } catch (Throwable $e) {
            // The cards have already moved on; a failed notice must not undo that.
            report($e);
        }
    }

    /** New card for a registered person who holds none. */
    public function issue(Request $request, Identity $identity): JsonResponse
    {
        $data = $request->validate(['valid_until' => 'nullable|date|after:today|before:+10 years']);

        try {
            $card = $this->lifecycle->issue($identity, $data['valid_until'] ?? null);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        AuditLogger::log('identity.card_issued', $card);

        return response()->json($card, 201);
    }

    public function replace(Request $request, IdentityCard $card): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|in:lost,damaged,renewal,details_changed',
            'valid_until' => 'nullable|date|after:today|before:+10 years',
        ]);

        try {
            $new = $this->lifecycle->replace($card, $data['reason'], $data['valid_until'] ?? null);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        AuditLogger::log('identity.card_replaced', $new, ['replaces' => $card->id, 'reason' => $data['reason']]);

        return response()->json($new, 201);
    }

    /** On-screen preview. It never carries the verification secret, so it cannot be turned into a working card. */
    public function preview(Identity $identity): JsonResponse
    {
        $card = $identity->latestCard()->first();
        $identity->load(IdentityProfile::RELATIONS);

        return response()->json(['card' => $this->face($identity, $card, false), 'school' => SchoolLetterhead::for(Tenant::school())]);
    }

    /** The card as it would look for a person not registered yet, so it can be judged while the form is filled in. */
    public function draft(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(Identity::CATEGORIES)],
            'student_id' => 'nullable|integer',
            'employee_id' => 'nullable|integer',
        ]);

        $school = Tenant::school();
        $isStudent = $data['category'] === Identity::STUDENT;
        $key = $isStudent ? 'student_id' : 'employee_id';
        $identity = (new Identity)->forceFill(['school_id' => $school->id, 'category' => $data['category'], $key => $data[$key] ?? null]);
        if ($identity->{$key} !== null) {
            // Students belong to a school only through an enrolment; employees are scoped by their own model.
            $record = $isStudent
                ? Student::whereHas('enrollments', fn ($q) => $q->where('school_id', $school->id))->findOrFail($identity->student_id)
                : Employee::findOrFail($identity->employee_id);
            $identity->setRelation($isStudent ? 'student' : 'employee', $record);
        }

        return response()->json([
            'card' => [...$this->face($identity, null, false), 'valid_until' => $this->lifecycle->defaultExpiry($identity)],
            'school' => SchoolLetterhead::for($school),
        ])->header('Cache-Control', 'no-store');
    }

    /** Marks approved cards as printed and returns what the printer needs, including each card's QR secret. */
    public function print(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:'.self::MAX_IDS, 'ids.*' => 'integer|distinct']);

        $printed = [];
        $skipped = [];
        foreach ($this->cards($data['ids']) as $card) {
            try {
                $updated = $this->lifecycle->apply($card, 'print');
                $printed[] = $this->face($card->identity, $updated, true);
            } catch (DomainException $e) {
                $skipped[] = ['id' => $card->id, 'name' => IdentityProfile::of($card->identity)['full_name'], 'reason' => $e->getMessage()];
            }
        }
        AuditLogger::log('identity.card_print', null, ['cards' => array_column($printed, 'card_id')]);

        return response()
            ->json(['cards' => $printed, 'skipped' => $skipped, 'school' => SchoolLetterhead::for(Tenant::school())])
            ->header('Cache-Control', 'no-store');
    }

    private function cards(array $ids)
    {
        return IdentityCard::with(array_map(fn ($r) => "identity.{$r}", IdentityProfile::RELATIONS))->whereKey($ids)->orderBy('id')->get();
    }

    /** What one card shows: the approved snapshot once submitted, the live records before that. */
    private function face(Identity $identity, ?IdentityCard $card, bool $printable): array
    {
        $approvedContent = $card && $card->snapshot && $card->status !== 'draft';
        $details = $approvedContent ? $card->snapshot : IdentityProfile::of($identity);
        unset($details['holder_active']);
        // The stored value is a path on the private disk; only the picture itself is sent.
        $details['signature'] = $approvedContent ? IdentityPhoto::dataUri('local', $details['signature'] ?? null) : null;

        $token = $printable && $card ? $this->lifecycle->token($card) : null;

        return [
            ...$details,
            'card_id' => $card?->id,
            'serial_number' => $card?->serial_number,
            'status' => $card?->effective_status,
            'valid_until' => $card?->valid_until?->toDateString(),
            'photo' => $approvedContent
                ? IdentityPhoto::dataUri('local', $card->photo_path)
                : IdentityPhoto::dataUri(...IdentityProfile::photo($identity)),
            'verify_path' => $token ? '/verify/'.Tenant::school()->slug.'/'.$token : null,
        ];
    }
}
