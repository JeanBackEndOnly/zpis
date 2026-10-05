<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Department extends Model
{
    use SoftDeletes;

    // Organizations that share this system (shown in the department form)
    public const ORGANIZATIONS = [
        'Zamboanga Puericulture Center',
        "Zamboanga Puericulture Maternity and Children's Hospital",
        'Zamboanga Puericulture School',
    ];

    protected $table = 'departments';

    protected $fillable = [
        'department_name',
        'department_code',
        'organization',
        'head_employee_id',
    ];

    protected $appends = ['head_name'];

    public function unit_sections(): HasMany
    {
        return $this->hasMany(UnitSection::class);
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(EmployeeInformation::class, 'department_id');
    }

    // The employee assigned as head of this department
    public function head(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'head_employee_id');
    }

    // Only filled when the "head.user" relation is loaded (avoids extra queries)
    public function getHeadNameAttribute(): ?string
    {
        $user = $this->relationLoaded('head') ? $this->head?->user : null;

        if (! $user) {
            return null;
        }

        return implode(' ', array_filter([
            $user->first_name,
            $user->middle_name,
            $user->last_name,
            $user->suffix,
        ]));
    }
}