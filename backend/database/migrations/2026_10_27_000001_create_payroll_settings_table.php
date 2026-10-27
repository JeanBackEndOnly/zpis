<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll step A1: payroll_settings.
 *
 * One row = one value of one setting that starts on "effective_from".
 * A change never overwrites old history: it adds a new row with a new effective date,
 * so a payroll period always reads the value that was in force on its dates.
 *
 * The default values are written out here on purpose, so this migration never changes
 * when the code changes later. The row dated 2000-01-01 is the starting value of each setting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50);
            $table->string('value', 500);
            $table->date('effective_from');
            $table->foreignId('updated_by')->nullable()
                ->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            // One value per setting per start date
            $table->unique(['key', 'effective_from'], 'payroll_settings_key_date_unique');
        });

        $now = now();

        $defaults = [
            'pay_frequency'           => 'semi_monthly',
            'cutoff_first_end_day'    => '15',
            'pay_date_delay_days'     => '5',
            'working_days_divisor'    => '261.00',
            'hours_per_day'           => '8.00',
            'rounding_rule'           => 'half_up',
            'late_undertime_treatment' => 'per_minute',
            'contribution_timing'     => 'second_cutoff',
            'deduction_priority'      => json_encode(['sss', 'philhealth', 'pagibig', 'tax', 'loans', 'other_deductions']),
        ];

        $rows = [];

        foreach ($defaults as $key => $value) {
            $rows[] = [
                'key'            => $key,
                'value'          => $value,
                'effective_from' => '2000-01-01',
                'updated_by'     => null,
                'reason'         => 'Starting value',
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        }

        DB::table('payroll_settings')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_settings');
    }
};