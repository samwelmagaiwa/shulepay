<?php

namespace App\Services\Identity;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Identity;
use App\Models\IdentityCard;
use App\Models\IdentityEvent;
use App\Support\Tenant;
use Closure;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * The only place a card changes state:
 * draft → pending_approval → approved → printed → active, with suspended / lost / revoked / replaced on the side.
 * Every change locks the row, checks the current status and is written to the history.
 */
class CardLifecycle
{
    /** action => statuses it may be applied to */
    private const ALLOWED = [
        'submit' => ['draft'],
        'approve' => ['pending_approval'],
        'reject' => ['pending_approval'],
        'sign' => ['approved', 'printed', 'active'],
        'print' => ['approved', 'printed', 'active'],
        'activate' => ['printed'],
        'suspend' => ['approved', 'printed', 'active'],
        'reactivate' => ['suspended'],
        'revoke' => ['pending_approval', 'approved', 'printed', 'active', 'suspended', 'lost'],
        'lost' => ['printed', 'active', 'suspended'],
    ];

    private const REPLACEABLE = ['printed', 'active', 'lost'];

    /** A new card for someone who holds none (an expired one is retired by it). */
    public function issue(Identity $identity, ?string $validUntil = null): IdentityCard
    {
        return $this->locked($identity, function (Identity $identity) use ($validUntil) {
            $open = $identity->cards()->whereIn('status', IdentityCard::OPEN)->lockForUpdate()->first();
            if ($open && ! $open->isExpired()) {
                throw new DomainException(__('messages.identity_has_open_card'));
            }
            if ($open) {
                $this->retire($open, 'expired');
            }

            return $this->draft($identity, $validUntil, $open);
        });
    }

    /** Replaces a lost, damaged or outdated card. The identity stays; the old card is kept as history. */
    public function replace(IdentityCard $card, string $reason, ?string $validUntil = null): IdentityCard
    {
        return $this->locked($card->identity, function (Identity $identity) use ($card, $reason, $validUntil) {
            $old = IdentityCard::whereKey($card->id)->lockForUpdate()->firstOrFail();
            if (! in_array($old->status, self::REPLACEABLE, true)) {
                throw new DomainException(__('messages.identity_action_not_allowed'));
            }
            $this->retire($old, $reason);

            return $this->draft($identity, $validUntil, $old);
        });
    }

    public function apply(IdentityCard $card, string $action, ?string $note = null): IdentityCard
    {
        return $this->locked($card->identity, function (Identity $identity) use ($card, $action, $note) {
            $card = IdentityCard::whereKey($card->id)->lockForUpdate()->firstOrFail();
            $from = $card->status;

            if (! in_array($from, self::ALLOWED[$action] ?? [], true)) {
                throw new DomainException(__('messages.identity_action_not_allowed'));
            }
            if (in_array($action, ['approve', 'sign', 'print', 'activate', 'reactivate'], true)) {
                $this->assertStillValid($card, $identity);
            }

            match ($action) {
                'submit' => $this->submit($card, $identity),
                'approve' => $this->approve($card),
                'reject' => $card->fill(['status' => 'draft', 'reason' => $note]),
                'sign' => $this->sign($card),
                'print' => $card->fill([
                    'status' => $from === 'active' ? 'active' : 'printed',
                    'printed_at' => now(),
                    'print_count' => $card->print_count + 1,
                ]),
                'activate' => $card->fill(['status' => 'active', 'activated_at' => now()]),
                'suspend' => $card->fill(['status' => 'suspended', 'previous_status' => $from, 'reason' => $note]),
                'reactivate' => $card->fill(['status' => $card->previous_status ?: 'approved', 'previous_status' => null, 'reason' => null]),
                'revoke', 'lost' => $card->fill(['status' => $action === 'lost' ? 'lost' : 'revoked', 'reason' => $note]),
            };
            $card->save();
            IdentityEvent::record($action, $identity, $card, $from, $note);

            return $card;
        });
    }

    /** The secret in the card's QR code; only for building a printable card. */
    public function token(IdentityCard $card): ?string
    {
        return $card->token_encrypted ? Crypt::decryptString($card->token_encrypted) : null;
    }

    private function submit(IdentityCard $card, Identity $identity): void
    {
        $profile = IdentityProfile::of($identity);
        if (! $profile['holder_active']) {
            throw new DomainException(__('messages.identity_holder_inactive'));
        }
        if (blank($profile['full_name']) || blank($profile['number'])) {
            throw new DomainException(__('messages.identity_missing_number'));
        }
        [$disk, $path] = IdentityProfile::photo($identity);
        $photo = $path ? IdentityPhoto::copyForCard($disk, $path) : null;
        if (! $photo) {
            throw new DomainException(__('messages.identity_missing_photo'));
        }
        IdentityPhoto::delete($card->photo_path);

        unset($profile['holder_active']);
        // A draft left past its date could never be approved, and only an issued card can be replaced.
        if ($card->valid_until->endOfDay()->isPast()) {
            $card->valid_until = $this->defaultExpiry($identity);
        }
        $card->fill(['status' => 'pending_approval', 'snapshot' => $profile, 'photo_path' => $photo, 'reason' => null]);
    }

    private function approve(IdentityCard $card): void
    {
        $token = bin2hex(random_bytes(20));
        $card->fill([
            'status' => 'approved',
            'approved_at' => now(),
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => Crypt::encryptString($token),
            'snapshot' => $this->signed($card->snapshot ?? []),
        ]);
    }

    /** For a card approved before its head of school had saved a signature, or by somebody else. */
    private function sign(IdentityCard $card): void
    {
        if (! empty($card->snapshot['signature'])) {
            throw new DomainException(__('messages.identity_already_signed'));
        }
        $snapshot = $this->signed($card->snapshot ?? []);
        if (empty($snapshot['signature'])) {
            throw new DomainException(__('messages.identity_no_signature'));
        }
        $card->snapshot = $snapshot;
    }

    /** Only a head of school's signature goes on a card, and only when that head is the one acting. */
    private function signed(array $snapshot): array
    {
        $user = auth()->user();
        $signature = $user && $user->hasAnyRole(UserRole::schoolHeads()) ? IdentitySignature::copyForCard($user) : null;

        return $signature ? [...$snapshot, 'signature' => $signature, 'signed_by' => $user->name] : $snapshot;
    }

    private function assertStillValid(IdentityCard $card, Identity $identity): void
    {
        if ($card->valid_until->endOfDay()->isPast()) {
            throw new DomainException(__('messages.identity_card_expired'));
        }
        if (! IdentityProfile::of($identity)['holder_active']) {
            throw new DomainException(__('messages.identity_holder_inactive'));
        }
    }

    private function retire(IdentityCard $card, string $reason): void
    {
        $from = $card->status;
        $card->update(['status' => 'replaced', 'reason' => $reason]);
        IdentityEvent::record('replaced', $card->identity, $card, $from, $reason);
    }

    private function draft(Identity $identity, ?string $validUntil, ?IdentityCard $replaces): IdentityCard
    {
        $card = IdentityCard::create([
            'identity_id' => $identity->id,
            'serial_number' => $this->serial(),
            'status' => 'draft',
            'valid_from' => now()->toDateString(),
            'valid_until' => $validUntil ?: $this->defaultExpiry($identity),
            'replaces_card_id' => $replaces?->id,
            'created_by' => Tenant::actorId(),
        ]);
        IdentityEvent::record('created', $identity, $card);

        return $card;
    }

    /**
     * Students: the end of the current academic year, or a year from today when that end is too close for
     * the card to be of use (or no later year has been opened yet). Staff: two years.
     */
    public function defaultExpiry(Identity $identity): string
    {
        if ($identity->category === Identity::STUDENT) {
            $end = AcademicYear::where('school_id', $identity->school_id)->where('is_current', true)->value('end_date');
            if ($end && now()->addDays(30)->lt($end)) {
                return substr((string) $end, 0, 10);
            }

            return now()->addYear()->toDateString();
        }

        return now()->addYears(2)->toDateString();
    }

    private function serial(): string
    {
        $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) Tenant::school()?->code)) ?: 'ID';
        do {
            $serial = $prefix.'-'.now()->format('y').'-'.strtoupper(Str::random(7));
        } while (IdentityCard::allSchools()->where('serial_number', $serial)->exists());

        return $serial;
    }

    /** Serialises everything that happens to one person's cards. */
    private function locked(Identity $identity, Closure $work): mixed
    {
        return $identity->getConnection()->transaction(function () use ($identity, $work) {
            return $work(Identity::whereKey($identity->id)->lockForUpdate()->firstOrFail()->load(IdentityProfile::RELATIONS));
        });
    }
}
