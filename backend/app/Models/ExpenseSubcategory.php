<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A second-level expense category: always under exactly one main category. */
class ExpenseSubcategory extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'category_id', 'name', 'description'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'subcategory_id');
    }
}
