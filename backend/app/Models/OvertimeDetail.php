<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeDetail extends Model
{
    public const STATUS_PENDING     = 'pending';
    public const STATUS_APPROVED    = 'approved';
    public const STATUS_DISAPPROVED = 'disapproved';
    public const STATUS_CANCELLED   = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_DISAPPROVED,
        self::STATUS_CANCELLED,
    ];

    // Statuses that still count (an employee has only one of these per date)
    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
    ];

    // One request covers at least 15 minutes and at most 12 hours
    public const MIN_HOURS = 0.25;
    public const MAX_HOURS = 12;

    // How far from today an overtime date may be (days)
    public const DAYS_BACK    = 30;
    public const DAYS_FORWARD = 30;

    protected $table = 'overtime_details';

    // Always load who endorsed the request (the Head), so HR and the employee can see it
    protected $with = ['endorser:id,first_name,last_name'];

    protected $fillable = [
        'employee_id',
        'overtime_date',
        'start_time',
        'end_time',
        'total_hours',
        'reason',
        'request_date',
        'overtime_status',
        'payroll_period_id',
        'reviewed_by',
        'reviewed_at',
        'review_remark',
        'endorsed_by',
        'endorsed_at',
        'endorse_remark',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'overtime_date' => 'date:Y-m-d',
            'request_date'  => 'date:Y-m-d',
            'total_hours'   => 'float',
            'reviewed_at'   => 'datetime',
            'endorsed_at'   => 'datetime',
            'cancelled_at'  => 'datetime',
        ];
    }

    public function employee_information(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    // The Head (of the department / unit) who endorsed this request, if any
    public function endorser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'endorsed_by')->withTrashed();
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    /**
     * Hours between two "HH:mm" times. An end time that is not later than the start time
     * means the overtime goes past midnight (22:00 -> 02:00 = 4 hours).
     * Rounded to 2 decimals, never trusted from the client.
     */
    public static function hoursBetween(string $start, string $end): float
    {
        $from = Carbon::createFromFormat('H:i', substr($start, 0, 5));
        $to   = Carbon::createFromFormat('H:i', substr($end, 0, 5));

        if ($to->lessThanOrEqualTo($from)) {
            $to->addDay();
        }

        return round($from->diffInMinutes($to) / 60, 2);
    }
}