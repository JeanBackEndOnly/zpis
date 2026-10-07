<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    public const METHOD_FINGERPRINT = 'fingerprint';
    public const METHOD_FACE = 'face';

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
    ];

    public function employee_information(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }
}