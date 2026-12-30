<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One person who may hold ID cards: a student, an employee, or an outside worker entered by hand. */
class Identity extends Model
{
    use BelongsToSchool;

    public const STUDENT = 'student';

    public const STAFF_CATEGORIES = ['teaching', 'administrative', 'non_teaching', 'security'];

    public const CATEGORIES = [self::STUDENT, ...self::STAFF_CATEGORIES];

    /** Categories that may be registered without an employee record. */
    public const EXTERNAL_CATEGORIES = ['non_teaching', 'security'];

    protected $fillable = [
        'school_id', 'category', 'student_id', 'employee_id', 'full_name', 'number', 'designation', 'unit',
        'blood_group', 'house', 'emergency_name', 'emergency_phone', 'photo_path', 'created_by',
    ];

    protected $hidden = ['photo_path'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function employee(): BelongsTo
    {
        // The identity decides the school; the one picked in the header must not hide its holder.
        return $this->belongsTo(Employee::class)->withoutGlobalScope('school')->withTrashed();
    }

    public function cards(): HasMany
    {
        return $this->hasMany(IdentityCard::class);
    }

    public function latestCard(): HasOne
    {
        return $this->hasOne(IdentityCard::class)->latestOfMany();
    }
}
