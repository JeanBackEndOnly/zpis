<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Personnel201File extends Model
{
    // Removed documents are archived (soft delete), never erased
    use SoftDeletes;

    // These values match the file_type enum in the personnel_201_files migration
    public const TYPES = [
        'communication',
        'certification',
        'training_certificates',
        'license_eligibility',
        'academic_credentials',
        'prescreening_requirements',
        'medical_certificate',
    ];

    // Protected documents (TOR, NBI / pre-screening, medical): only an admin can remove them
    public const PROTECTED_TYPES = [
        'academic_credentials',
        'prescreening_requirements',
        'medical_certificate',
    ];

    protected $table = 'personnel_201_files';

    protected $fillable = [
        'employee_id',
        'file_name',
        'file_type',
        'file',
        'uploaded_by',
        'is_protected',
        'replaced_by_id',
        'deleted_by',
        'delete_reason',
    ];

    protected $casts = [
        'is_protected' => 'boolean',
    ];

    // The storage path stays on the server; clients download through the API
    protected $hidden = ['file'];

    protected $appends = ['extension'];

    public static function isProtectedType(?string $type): bool
    {
        return in_array($type, self::PROTECTED_TYPES, true);
    }

    public function getExtensionAttribute(): string
    {
        return strtolower(pathinfo((string) $this->file, PATHINFO_EXTENSION));
    }

    public function employee_information(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}