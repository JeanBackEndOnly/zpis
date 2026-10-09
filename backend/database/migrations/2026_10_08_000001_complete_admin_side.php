<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 201 documents: add the "Employment Contract" type and flag the protected types.
 * Protected = contracts, TOR (academic credentials), NBI (pre-screening), medical.
 * Assumes MySQL/MariaDB, like the earlier role-permission migration.
 */
return new class extends Migration
{
    private const PROTECTED = [
        'employment_contract',
        'academic_credentials',
        'prescreening_requirements',
        'medical_certificate',
    ];

    public function up(): void
    {
        DB::statement("ALTER TABLE personnel_201_files MODIFY file_type
            ENUM('communication','certification','training_certificates','license_eligibility',
                 'academic_credentials','prescreening_requirements','medical_certificate','employment_contract')
            NOT NULL");

        DB::table('personnel_201_files')
            ->whereIn('file_type', self::PROTECTED)
            ->update(['is_protected' => true]);
    }

    public function down(): void
    {
        DB::table('personnel_201_files')
            ->where('file_type', 'employment_contract')
            ->update(['file_type' => 'communication']);

        DB::statement("ALTER TABLE personnel_201_files MODIFY file_type
            ENUM('communication','certification','training_certificates','license_eligibility',
                 'academic_credentials','prescreening_requirements','medical_certificate')
            NOT NULL");
    }
};