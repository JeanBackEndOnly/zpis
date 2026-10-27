<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll step A2: holidays.
 *
 * The holiday calendar used for holiday pay and holiday overtime.
 *  - type  : regular, special non-working, special working, local
 *  - scope : "all" (every department) or "department" (only the department in department_id)
 *  - year  : kept next to the date so a year can be listed and copied quickly
 *
 * The type list is written out here on purpose, so this migration never changes
 * when the model constants change later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('holiday_date');
            $table->string('name', 100);
            $table->enum('type', ['regular', 'special_non_working', 'special_working', 'local']);
            $table->unsignedSmallInteger('year');
            $table->enum('scope', ['all', 'department'])->default('all');
            $table->foreignId('department_id')->nullable()
                ->constrained('departments')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('created_by')->nullable()
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('updated_by')->nullable()
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->index(['year', 'holiday_date']);
            // A date can have one holiday for everyone and one per department
            // (the "all" row has no department, so the service checks that one too)
            $table->unique(['holiday_date', 'department_id'], 'holidays_date_department_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};