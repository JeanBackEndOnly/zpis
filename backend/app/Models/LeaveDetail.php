<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeaveDetail extends Model
{
    use SoftDeletes; // leave is archived / cancelled, never wiped

    public const TYPE_SPECIAL  = 'special_leave';
    public const TYPE_VACATION = 'vacation_leave';
    public const TYPE_SICK     = 'sick_leave';
    public const TYPE_OTHERS   = 'others_leave';

    public const TYPES = [
        self::TYPE_VACATION,
        self::TYPE_SICK,
        self::TYPE_SPECIAL,
        self::TYPE_OTHERS,
    ];

    // These values match the enum in the leave_details migration
    public const STATUS_PENDING     = 'pending';
    public const STATUS_APPROVED    = 'approve';
    public const STATUS_DISAPPROVED = 'disapproved';
    public const STATUS_CANCELLATION_REQUESTED = 'cancellation_requested';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_DISAPPROVED,
        self::STATUS_CANCELLATION_REQUESTED,
        self::STATUS_CANCELLED,
    ];

    // Statuses that still hold the employee's dates (and, when approved, their credits)
    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_CANCELLATION_REQUESTED,
    ];

    // leave_details.leave_type => leave_credits.leave_type
    // Every leave type, including "others" leave, is deducted from its own leave credits
    public const CREDIT_TYPES = [
        self::TYPE_VACATION => 'vacation',
        self::TYPE_SICK     => 'sick',
        self::TYPE_SPECIAL  => 'special',
        self::TYPE_OTHERS   => 'others',
    ];

    protected $table = 'leave_details';

    // Always load who endorsed the request (the Head), so HR and the employee can see it
    protected $with = ['endorser:id,first_name,last_name'];

    protected $fillable = [
        'employee_id',
        'leave_type',
        'others_specify',
        'purpose',
        'number_of_days',
        'contact',
        'section_head',
        'department_head',
        'medical_proof',
        'request_date',
        'leave_status',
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
            'number_of_days' => 'integer',
            'request_date'   => 'date:Y-m-d',
            'reviewed_at'    => 'datetime',
            'endorsed_at'    => 'datetime',
            'cancelled_at'   => 'datetime',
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

    public function leave_dates(): HasMany
    {
        return $this->hasMany(LeaveDate::class, 'leave_id')->orderBy('leave_date');
    }

    /**
     * The matching leave_credits type, or null when this leave does not use credits.
     */
    public function creditType(): ?string
    {
        return self::CREDIT_TYPES[$this->leave_type] ?? null;
    }
}