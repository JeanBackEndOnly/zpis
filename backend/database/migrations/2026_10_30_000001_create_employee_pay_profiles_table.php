<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll step P1: employee_pay_profiles.
 *
 * One row per employee with what payroll needs to know about how that person is paid:
 * pay frequency, payment method (cash or bank), bank name, account number (stored encrypted),
 * tax setting, which of SSS / PhilHealth / Pag-IBIG apply, and the separation date.
 *
 * What is NOT here on purpose:
 *  - the salary and its history stay in employment_details (Admin and HR change them from the employee profile)
 *  - the SSS, PhilHealth, Pag-IBIG and TIN numbers stay in employee_information
 *
 * Every employee that exists today gets a starting profile. The values are written out here on purpose,
 * so this migration never changes when the code changes. A new employee gets a profile the first time
 * Payroll opens it (see App\Services\Payroll\PayProfileService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_pay_profiles', function (Blueprint $table) {
            $table->id();

            // One profile per employee. restrictOnDelete: like the other payroll tables, never silently removed.
            $table->foreignId('employee_id')
                ->unique()
                ->constrained('employee_information')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->enum('pay_frequency', ['semi_monthly', 'monthly', 'weekly'])->default('semi_monthly');
            $table->enum('payment_method', ['cash', 'bank'])->default('cash');
            $table->string('bank_name', 100)->nullable();
            $table->text('account_number')->nullable(); // encrypted by the model, never sent in API responses
            $table->enum('tax_setting', ['withholding', 'exempt'])->default('withholding');
            $table->boolean('sss_applicable')->default(true);
            $table->boolean('philhealth_applicable')->default(true);
            $table->boolean('pagibig_applicable')->default(true);
            $table->date('separation_date')->nullable();

            $table->foreignId('updated_by')->nullable()
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamps();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_pay_profiles');
    }

    /** A starting profile for every employee that already exists (archived ones included, so history stays complete). */
    private function backfill(): void
    {
        // Start from the company pay frequency that is in force today (Payroll Settings, step A1)
        $frequency = DB::table('payroll_settings')
            ->where('key', 'pay_frequency')
            ->whereDate('effective_from', '<=', now()->toDateString())
            ->orderByDesc('effective_from')
            ->value('value');

        if (! in_array($frequency, ['semi_monthly', 'monthly', 'weekly'], true)) {
            $frequency = 'semi_monthly';
        }

        $now  = now();
        $rows = [];

        foreach (DB::table('employee_information')->pluck('id') as $employeeId) {
            $rows[] = [
                'employee_id'           => $employeeId,
                'pay_frequency'         => $frequency,
                'payment_method'        => 'cash',
                'tax_setting'           => 'withholding',
                'sss_applicable'        => true,
                'philhealth_applicable' => true,
                'pagibig_applicable'    => true,
                'created_at'            => $now,
                'updated_at'            => $now,
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('employee_pay_profiles')->insert($chunk);
        }
    }
};