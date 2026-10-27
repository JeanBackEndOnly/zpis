<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll step A3: the tables the payroll computation looks up.
 *
 *  contribution_tables  SSS, PhilHealth and Pag-IBIG brackets (employee share, employer share)
 *  tax_tables           withholding tax brackets per period type
 *  rate_tables          overtime and premium multipliers by day type
 *  deduction_types      kinds of deduction (priority, loan or not, has a balance or not)
 *  earning_types        kinds of earning (taxable or not, recurring or not)
 *
 * Every row has an effective date (effective_from, and effective_to when it was retired or replaced).
 * A bracket is "from bracket_min (included) up to bracket_max (not included)"; no bracket_max = no upper limit.
 *
 * Contribution and tax tables are NOT filled here: load the official schedules that are in force
 * from the Payroll Tables screen. The rate table and the types start with the usual values and can be edited.
 * The lists of values are written out here on purpose, so this migration never changes when the code changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribution_tables', function (Blueprint $table) {
            $table->id();
            $table->enum('agency', ['sss', 'philhealth', 'pagibig']);
            $table->decimal('bracket_min', 12, 2);
            $table->decimal('bracket_max', 12, 2)->nullable();
            // fixed = the shares are peso amounts; rate = the shares are percents of the salary
            $table->enum('calc_type', ['fixed', 'rate'])->default('fixed');
            $table->decimal('employee_share', 12, 4)->default(0);
            $table->decimal('employer_share', 12, 4)->default(0);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->index(['agency', 'effective_from']);
        });

        Schema::create('tax_tables', function (Blueprint $table) {
            $table->id();
            $table->enum('period_type', ['monthly', 'semi_monthly', 'weekly']);
            $table->decimal('bracket_min', 12, 2);
            $table->decimal('bracket_max', 12, 2)->nullable();
            $table->decimal('base_tax', 12, 2)->default(0);
            $table->decimal('rate_on_excess', 7, 4)->default(0); // percent
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->index(['period_type', 'effective_from']);
        });

        Schema::create('rate_tables', function (Blueprint $table) {
            $table->id();
            $table->enum('day_type', [
                'all',
                'ordinary',
                'rest_day',
                'special_working',
                'special_holiday',
                'special_holiday_rest_day',
                'regular_holiday',
                'regular_holiday_rest_day',
            ]);
            // worked = pay for the first hours of work, overtime = pay beyond the working day,
            // not_worked = pay when the day is not worked, night_differential = extra for night hours
            $table->enum('component', ['worked', 'overtime', 'not_worked', 'night_differential']);
            $table->decimal('multiplier', 8, 4);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->index(['day_type', 'component', 'effective_from']);
        });

        Schema::create('deduction_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->unsignedSmallInteger('priority')->default(100); // lower number = taken first
            $table->boolean('is_loan')->default(false);
            $table->boolean('has_balance')->default(false);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamps();
        });

        Schema::create('earning_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('taxable')->default(true);
            $table->boolean('recurring')->default(false);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->timestamps();
        });

        $this->seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('earning_types');
        Schema::dropIfExists('deduction_types');
        Schema::dropIfExists('rate_tables');
        Schema::dropIfExists('tax_tables');
        Schema::dropIfExists('contribution_tables');
    }

    private function seed(): void
    {
        $now   = now();
        $start = '2000-01-01';

        // Usual overtime and premium multipliers (day type, worked, overtime, not worked)
        $rates = [
            ['ordinary',                 '1.0000', '1.2500', '0.0000'],
            ['rest_day',                 '1.3000', '1.6900', '0.0000'],
            ['special_working',          '1.0000', '1.2500', '0.0000'],
            ['special_holiday',          '1.3000', '1.6900', '0.0000'],
            ['special_holiday_rest_day', '1.5000', '1.9500', '0.0000'],
            ['regular_holiday',          '2.0000', '2.6000', '1.0000'],
            ['regular_holiday_rest_day', '2.6000', '3.3800', '1.0000'],
        ];

        $rows = [];

        foreach ($rates as [$dayType, $worked, $overtime, $notWorked]) {
            foreach (['worked' => $worked, 'overtime' => $overtime, 'not_worked' => $notWorked] as $component => $multiplier) {
                $rows[] = [
                    'day_type'       => $dayType,
                    'component'      => $component,
                    'multiplier'     => $multiplier,
                    'effective_from' => $start,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ];
            }
        }

        // Night differential: an extra 10% of the hourly rate for each night hour, on any day type
        $rows[] = [
            'day_type'       => 'all',
            'component'      => 'night_differential',
            'multiplier'     => '0.1000',
            'effective_from' => $start,
            'created_at'     => $now,
            'updated_at'     => $now,
        ];

        DB::table('rate_tables')->insert($rows);

        DB::table('deduction_types')->insert([
            ['name' => 'SSS loan',        'priority' => 10, 'is_loan' => true,  'has_balance' => true,  'effective_from' => $start, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Pag-IBIG loan',   'priority' => 20, 'is_loan' => true,  'has_balance' => true,  'effective_from' => $start, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Company loan',    'priority' => 30, 'is_loan' => true,  'has_balance' => true,  'effective_from' => $start, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cash advance',    'priority' => 40, 'is_loan' => true,  'has_balance' => true,  'effective_from' => $start, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Other deduction', 'priority' => 90, 'is_loan' => false, 'has_balance' => false, 'effective_from' => $start, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('earning_types')->insert([
            ['name' => 'Commission', 'taxable' => true, 'recurring' => false, 'effective_from' => $start, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Back pay',   'taxable' => true, 'recurring' => false, 'effective_from' => $start, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Correction', 'taxable' => true, 'recurring' => false, 'effective_from' => $start, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Bonus',      'taxable' => true, 'recurring' => false, 'effective_from' => $start, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }
};