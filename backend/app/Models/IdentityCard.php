<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdentityCard extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['draft', 'pending_approval', 'approved', 'printed', 'active', 'suspended', 'lost', 'revoked', 'replaced'];

    /** A person holds at most one of these at a time. */
    public const OPEN = ['draft', 'pending_approval', 'approved', 'printed', 'active', 'suspended', 'lost'];

    /** Statuses that turn into "expired" once the validity date has passed. */
    public const EXPIRABLE = ['approved', 'printed', 'active'];

    protected $fillable = [
        'school_id', 'identity_id', 'serial_number', 'status', 'previous_status', 'valid_from', 'valid_until', 'snapshot',
        'photo_path', 'token_hash', 'token_encrypted', 'replaces_card_id', 'reason', 'approved_at', 'printed_at',
        'activated_at', 'print_count', 'created_by',
    ];

    /** The verification secret and file paths never leave the server through model serialisation. */
    protected $hidden = ['token_hash', 'token_encrypted', 'photo_path', 'snapshot'];

    protected $casts = [
        'valid_from' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d', 'snapshot' => 'array',
        'approved_at' => 'datetime', 'printed_at' => 'datetime', 'activated_at' => 'datetime',
    ];

    protected $appends = ['effective_status'];

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class);
    }

    public function isExpired(): bool
    {
        return in_array($this->status, self::EXPIRABLE, true) && $this->valid_until->endOfDay()->isPast();
    }

    public function getEffectiveStatusAttribute(): string
    {
        return $this->isExpired() ? 'expired' : (string) $this->status;
    }

    public function scopeEffective(Builder $query, string $status): Builder
    {
        $today = now()->toDateString();

        if ($status === 'expired') {
            return $query->whereIn('status', self::EXPIRABLE)->whereDate('valid_until', '<', $today);
        }
        $query->where('status', $status);

        return in_array($status, self::EXPIRABLE, true) ? $query->whereDate('valid_until', '>=', $today) : $query;
    }
}
