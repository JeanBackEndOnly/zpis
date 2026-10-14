<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Personnel201File extends Model
{
    // Removing a document archives it (soft delete). The file stays on disk until an admin purges it.
    use SoftDeletes;

    // These values match the file_type enum in the personnel_201_files migrations
    public const TYPES = [
        'communication',
        'certification',
        'training_certificates',
        'license_eligibility',
        'academic_credentials',
        'prescreening_requirements',
        'medical_certificate',
        'employment_contract',
    ];

    // Protected documents: contracts, TOR (academic credentials), NBI / government IDs (pre-screening), medical.
    // Flagged in the 201 file (lock icon). HR and Admin can still manage them.
    public const PROTECTED_TYPES = [
        'employment_contract',
        'academic_credentials',
        'prescreening_requirements',
        'medical_certificate',
    ];

    // The ONLY document types a Head / Employee may replace, edit or remove in their OWN 201 file.
    // Contracts, government IDs / NBI (pre-screening), communication and license documents are
    // locked: they can be added, but changed or removed only by HR / Admin.
    public const OWN_EDITABLE_TYPES = [
        'certification',
        'training_certificates',
        'academic_credentials',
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

    // The storage path stays on the server; clients download through the API
    protected $hidden = ['file'];

    protected $appends = ['extension', 'own_editable'];

    protected function casts(): array
    {
        return [
            'is_protected' => 'boolean',
        ];
    }

    public static function isProtectedType(?string $type): bool
    {
        return in_array($type, self::PROTECTED_TYPES, true);
    }

    public static function isOwnEditableType(?string $type): bool
    {
        return in_array($type, self::OWN_EDITABLE_TYPES, true);
    }

    // True when the owner (Head / Employee) may replace, edit or remove this document themselves
    public function getOwnEditableAttribute(): bool
    {
        return self::isOwnEditableType($this->file_type);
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
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function remover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by')->withTrashed();
    }
}