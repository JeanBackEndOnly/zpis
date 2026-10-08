<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\EmployeeInformation;

#[Fillable([
    'first_name', 'middle_name', 'last_name', 'suffix', 'contact',
    'sex', 'civil_status', 'citizenship', 'religion', 'birthday', 'birthPlace',
    'email', 'password', 'user_role', 'status',
])]
#[Hidden(['password', 'remember_token', 'fingerprint_template', 'face_descriptor'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    // Always include the computed full name in JSON responses
    protected $appends = ['full_name'];

    // Roles
    public const ROLE_ADMIN    = 'admin';
    public const ROLE_HR       = 'hr';
    public const ROLE_PAYROLL  = 'payroll';
    public const ROLE_HEAD     = 'head';
    public const ROLE_EMPLOYEE = 'employee';

    public const ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_HR,
        self::ROLE_PAYROLL,
        self::ROLE_HEAD,
        self::ROLE_EMPLOYEE,
    ];

    // Roles that HR is allowed to create, view, and edit
    public const HR_MANAGEABLE_ROLES = [
        self::ROLE_EMPLOYEE,
        self::ROLE_HEAD,
        self::ROLE_PAYROLL,
    ];

    // Statuses
    public const STATUS_ACTIVE      = 'Active';
    public const STATUS_DEACTIVATED = 'Deactivated';
    public const STATUS_INACTIVE    = 'Inactive';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_DEACTIVATED,
        self::STATUS_INACTIVE,
    ];

protected function casts(): array
{
    return [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        // Biometrics are encrypted at rest and never sent in API responses
        'fingerprint_template' => 'encrypted:array',
        'face_descriptor' => 'encrypted:array',
        'fingerprint_enrolled_at' => 'datetime',
        'face_enrolled_at' => 'datetime',
        'biometric_consent_at' => 'datetime',
    ];
}
    /*
    |--------------------------------------------------------------------------
    | Role helpers
    |--------------------------------------------------------------------------
    */

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->user_role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->user_role === self::ROLE_ADMIN;
    }

    public function isHr(): bool
    {
        return $this->user_role === self::ROLE_HR;
    }

    public function isPayroll(): bool
    {
        return $this->user_role === self::ROLE_PAYROLL;
    }

    public function isHead(): bool
    {
        return $this->user_role === self::ROLE_HEAD;
    }

    public function isEmployee(): bool
    {
        return $this->user_role === self::ROLE_EMPLOYEE;
    }

    /*
    |--------------------------------------------------------------------------
    | Status helpers
    |--------------------------------------------------------------------------
    */

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isDeactivated(): bool
    {
        return $this->status === self::STATUS_DEACTIVATED;
    }

    public function isInactive(): bool
    {
        return $this->status === self::STATUS_INACTIVE;
    }

    /*
    |--------------------------------------------------------------------------
    | Query scopes
    |--------------------------------------------------------------------------
    */

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeRole(Builder $query, string ...$roles): Builder
    {
        return $query->whereIn('user_role', $roles);
    }

    public function getFullNameAttribute(): string
    {
        return implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
            $this->suffix,
        ]));
    }

    public function employee_information(){
        return $this->hasOne(EmployeeInformation::class);
    }

    public function fingerprintEnrolledBy()
    {
        return $this->belongsTo(User::class, 'fingerprint_enrolled_by')->withTrashed();
    }

    public function faceEnrolledBy()
    {
        return $this->belongsTo(User::class, 'face_enrolled_by')->withTrashed();
    }
}