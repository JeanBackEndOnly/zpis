<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'fingerprint_enrolled_by')) {
                $table->foreignId('fingerprint_enrolled_by')->nullable()->after('fingerprint_enrolled_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'face_enrolled_by')) {
                $table->foreignId('face_enrolled_by')->nullable()->after('face_enrolled_at')
                    ->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['fingerprint_enrolled_by', 'face_enrolled_by'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }
        });
    }
};
