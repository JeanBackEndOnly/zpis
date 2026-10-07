<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attendance extends Model
{
    use SoftDeletes; // attendance is archived, never wiped

    public const METHOD_FINGERPRINT = 'fingerprint';
    public const METHOD_FACE = 'face';

    public const STATUSES = ['present', 'late', 'leave', 'absent', 'undertime'];

    protected $table = 'attendance';

    // "date" and the time columns are kept as plain strings (Y-m-d and H:i:s) on purpose.
    protected $fillable = [
        'employee_id',
        'time_in',
        'time_in_method',
        'time_out',
        'time_out_method',
        'date',
        'attendance_status',
        'late_minutes',
        'undertime_minutes',
        'is_edited',
        'edited_by',
        'edited_at',
        'edit_remark',
    ];

    protected function casts(): array
    {
        return [
            'late_minutes'      => 'integer',
            'undertime_minutes' => 'integer',
            'is_edited'         => 'boolean',
            'edited_at'         => 'datetime',
        ];
    }

    public function employee_information(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id')->withTrashed();
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by')->withTrashed();
    }
}