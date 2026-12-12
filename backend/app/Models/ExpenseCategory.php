<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends Model
{
    protected $fillable = ['school_id', 'name', 'type', 'description'];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** The optional second level; the school scope of ExpenseSubcategory keeps each school to its own. */
    public function subcategories(): HasMany
    {
        return $this->hasMany(ExpenseSubcategory::class, 'category_id')->orderBy('name');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'category_id');
    }
}
