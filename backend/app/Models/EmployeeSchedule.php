<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSchedule extends Model
{
    protected $table = 'employee_schedule';

    protected $fillable = [
        'employee_id',
        'schedule_id',
        'effective_date',
        'schedule_batch_id',
        'schedule_date',
        'unit_section_id',
    ];

    protected function casts(): array
    {
        return [
            'effective_date' => 'date:Y-m-d',
            'schedule_date'  => 'date:Y-m-d',
        ];
    }

    public function schedule_template(): BelongsTo
    {
        return $this->belongsTo(ScheduleTemplate::class, 'schedule_id');
    }

    public function employee_information(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }

    // The head's schedule request this row belongs to (null = assigned directly)
    public function schedule_batch(): BelongsTo
    {
        return $this->belongsTo(ScheduleBatch::class, 'schedule_batch_id');
    }
}