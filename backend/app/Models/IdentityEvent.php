<?php

namespace App\Models;

use App\Support\Tenant;
use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The module's append-only history: who did what to which identity or card. */
class IdentityEvent extends Model
{
    use BelongsToSchool;

    public const UPDATED_AT = null;

    protected $fillable = ['school_id', 'identity_id', 'identity_card_id', 'action', 'from_status', 'to_status', 'note', 'user_id', 'user_name', 'ip_address'];

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class);
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(IdentityCard::class, 'identity_card_id');
    }

    public static function record(string $action, Identity $identity, ?IdentityCard $card = null, ?string $from = null, ?string $note = null): void
    {
        self::create([
            'identity_id' => $identity->id,
            'identity_card_id' => $card?->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $card?->status,
            'note' => $note,
            'user_id' => Tenant::actorId(),
            'user_name' => auth()->user()?->name,
            'ip_address' => request()->ip(),
        ]);
    }
}
