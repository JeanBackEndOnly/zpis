<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class UnitSection extends Model
{
    use SoftDeletes;

    protected $table = 'unit_section';

    protected $fillable = [
        'department_id',
        'unit_section_name',
        'unit_section_code',
        'head_employee_id',
    ];

    protected $appends = ['head_name'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(EmployeeInformation::class, 'unit_section_id');
    }

    // The employee assigned as head of this unit/section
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