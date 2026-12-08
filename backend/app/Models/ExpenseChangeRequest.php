<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseChangeRequest extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'school_id', 'expense_id', 'requested_by', 'changes', 'original', 'reason',
        'status', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected $casts = ['changes' => 'array', 'original' => 'array', 'decided_at' => 'datetime'];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
