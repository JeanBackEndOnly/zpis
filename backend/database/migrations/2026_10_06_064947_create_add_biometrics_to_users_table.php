<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Fingerprint: enrolled template from the U.are.U reader (base64 text).
            // longText because the encrypted cast makes the stored value much longer.
            $table->longText('fingerprint_template')->nullable()->after('profile_picture');
            $table->timestamp('fingerprint_enrolled_at')->nullable()->after('fingerprint_template');

            // Face recognition: face descriptor (e.g. 128 numbers from face-api.js) as JSON.
            $table->longText('face_descriptor')->nullable()->after('fingerprint_enrolled_at');
            $table->timestamp('face_enrolled_at')->nullable()->after('face_descriptor');

            // Biometrics are sensitive personal data, so record when the user agreed.
            $table->timestamp('biometric_consent_at')->nullable()->after('face_enrolled_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'fingerprint_template',
                'fingerprint_enrolled_at',
                'face_descriptor',
                'face_enrolled_at',
                'biometric_consent_at',
            ]);
        });
    }
};