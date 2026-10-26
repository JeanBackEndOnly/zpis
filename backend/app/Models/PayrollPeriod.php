<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One payroll cut-off (for example 1 to 15 June).
 *
 * Life of a period:
 *   Draft -> Open -> Computed -> Under Review -> Approved -> Released -> Closed
 * with a few ways back (see TRANSITIONS). Use transitionTo() to move it, never set
 * "status" by hand: it is not mass assignable on purpose.
 */
class PayrollPeriod extends Model
{
    public const STATUS_DRAFT        = 'Draft';
    public const STATUS_OPEN         = 'Open';
    public const STATUS_COMPUTED     = 'Computed';
    public const STATUS_UNDER_REVIEW = 'Under Review';
    public const STATUS_APPROVED     = 'Approved';
    public const STATUS_RELEASED     = 'Released';
    public const STATUS_CLOSED       = 'Closed';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_OPEN,
        self::STATUS_COMPUTED,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_RELEASED,
        self::STATUS_CLOSED,
    ];

    /**
     * Which status may follow which.
     *  - Computed -> Computed is NOT a move: a recompute keeps the status.
     *  - Under Review -> Computed : Admin rejected the run, Payroll fixes it.
     *  - Approved -> Under Review : Admin withdraws an approval before release.
     *  - Released -> Computed     : Admin reopens a released period (reason required, logged).
     *  - Closed is final.
     */
    public const TRANSITIONS = [
        self::STATUS_DRAFT        => [self::STATUS_OPEN],
        self::STATUS_OPEN         => [self::STATUS_COMPUTED, self::STATUS_DRAFT],
        self::STATUS_COMPUTED     => [self::STATUS_UNDER_REVIEW, self::STATUS_OPEN],
        self::STATUS_UNDER_REVIEW => [self::STATUS_APPROVED, self::STATUS_COMPUTED],
        self::STATUS_APPROVED     => [self::STATUS_RELEASED, self::STATUS_UNDER_REVIEW],
        self::STATUS_RELEASED     => [self::STATUS_CLOSED, self::STATUS_COMPUTED],
        self::STATUS_CLOSED       => [],
    ];

    /** From approval on, the attendance, leave and overtime inside the period are locked. */
    public const LOCKED_STATUSES = [
        self::STATUS_APPROVED,
        self::STATUS_RELEASED,
        self::STATUS_CLOSED,
    ];

    public const TYPE_MONTHLY      = 'monthly';
    public const TYPE_SEMI_MONTHLY = 'semi_monthly';
    public const TYPE_WEEKLY       = 'weekly';

    public const TYPES = [
        self::TYPE_MONTHLY,
        self::TYPE_SEMI_MONTHLY,
        self::TYPE_WEEKLY,
    ];

    protected $table = 'payroll_periods';

    // A new period always starts as a Draft
    protected $attributes = [
        'status'      => self::STATUS_DRAFT,
        'period_type' => self::TYPE_SEMI_MONTHLY,
    ];

    // "status" is missing on purpose: it only changes through transitionTo()
    protected $fillable = [
        'period_start',
        'period_end',
        'pay_date',
        'period_type',
        'created_by',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'approval_remark',
        'rejection_remark',
        'released_by',
        'released_at',
        'closed_at',
        'reopened_by',
        'reopened_at',
        'reopen_reason',
        'total_employees',
        'total_gross',
        'total_deductions',
        'total_net',
        'total_employer_share',
    ];

    protected function casts(): array
    {
        return [
            'period_start'         => 'date:Y-m-d',
            'period_end'           => 'date:Y-m-d',
            'pay_date'             => 'date:Y-m-d',
            'submitted_at'         => 'datetime',
            'approved_at'          => 'datetime',
            'released_at'          => 'datetime',
            'closed_at'            => 'datetime',
            'reopened_at'          => 'datetime',
            'total_employees'      => 'integer',
            'total_gross'          => 'decimal:2',
            'total_deductions'     => 'decimal:2',
            'total_net'            => 'decimal:2',
            'total_employer_share' => 'decimal:2',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function details(): HasMany
    {
        return $this->hasMany(PayrollDetail::class, 'payroll_period_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Status rules
    |--------------------------------------------------------------------------
    */

    /** @return array<int, string> the statuses that may follow $from */
    public static function allowedNext(string $from): array
    {
        return self::TRANSITIONS[$from] ?? [];
    }

    public function canTransitionTo(string $to): bool
    {
        return in_array($to, self::allowedNext((string) $this->status), true);
    }

    /** @throws DomainException when the move is not allowed */
    public function assertCanTransitionTo(string $to): void
    {
        if (! in_array($to, self::STATUSES, true)) {
            throw new DomainException("\"{$to}\" is not a payroll period status.");
        }

        if (! $this->canTransitionTo($to)) {
            throw new DomainException(
                "A payroll period that is \"{$this->status}\" cannot move to \"{$to}\"."
            );
        }
    }

    /**
     * Move the period to a new status and save it.
     * $attributes are saved together with the status (for example approved_by and approved_at).
     *
     * @param  array<string, mixed>  $attributes
     * @throws DomainException when the move is not allowed
     */
    public function transitionTo(string $to, array $attributes = []): static
    {
        $this->assertCanTransitionTo($to);

        $this->forceFill(['status' => $to] + $attributes)->save();

        return $this;
    }

    // Approved, Released or Closed: attendance, leave and overtime inside it are locked (step H3)
    public function isLocked(): bool
    {
        return in_array($this->status, self::LOCKED_STATUSES, true);
    }

    // Payroll can still compute while the period is Open or Computed
    public function isComputable(): bool
    {
        return in_array($this->status, [self::STATUS_OPEN, self::STATUS_COMPUTED], true);
    }

    public function isReleased(): bool
    {
        return in_array($this->status, [self::STATUS_RELEASED, self::STATUS_CLOSED], true);
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeStatus(Builder $query, string ...$statuses): Builder
    {
        return $query->whereIn('status', $statuses);
    }

    // Periods whose dates cover $date (Y-m-d)
    public function scopeContainingDate(Builder $query, string $date): Builder
    {
        return $query->whereDate('period_start', '<=', $date)
            ->whereDate('period_end', '>=', $date);
    }

    // Periods that are approved or later (the locked ones)
    public function scopeLocked(Builder $query): Builder
    {
        return $query->whereIn('status', self::LOCKED_STATUSES);
    }
}