<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employee > My 201 File (Role-Permission Matrix: "Own, limited fields: contact number, address,
 * emergency contact"). The contact number is users.contact and the address columns already exist,
 * so only the emergency contact is new.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_information', function (Blueprint $table) {
            $table->string('emergency_contact_name')->nullable()->after('zip_code');
            $table->string('emergency_contact_relationship', 100)->nullable()->after('emergency_contact_name');
            $table->string('emergency_contact_number', 30)->nullable()->after('emergency_contact_relationship');
        });
    }

    public function down(): void
    {
        Schema::table('employee_information', function (Blueprint $table) {
            $table->dropColumn([
                'emergency_contact_name',
                'emergency_contact_relationship',
                'emergency_contact_number',
            ]);
        });
    }
};