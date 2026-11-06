<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll step X3: field-level protection of the government ID numbers.
 *
 * employee_information.sss_no, philhealth_no, pagibig_no and tin_no were plain text (string 255). The model now
 * casts them as "encrypted" (App\Models\EmployeeInformation), which needs room for the longer encrypted text, so:
 *   1. the four columns become TEXT (still nullable), and
 *   2. every number that is already saved is encrypted in place.
 *
 * Safe to run twice: a value that already decrypts with the current APP_KEY is left alone.
 * IMPORTANT: keep APP_KEY safe and in the backup. Without it the encrypted numbers cannot be read again.
 *
 * (The bank account number in employee_pay_profiles has been encrypted since step P1.)
 */
return new class extends Migration
{
    private const COLUMNS = ['sss_no', 'philhealth_no', 'pagibig_no', 'tin_no'];

    public function up(): void
    {
        Schema::table('employee_information', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                $table->text($column)->nullable()->change();
            }
        });

        $this->convert(fn (string $plain) => Crypt::encryptString($plain), fn (string $stored) => $this->isEncrypted($stored));
    }

    public function down(): void
    {
        // Back to plain text, so the old code can read the numbers again
        $this->convert(fn (string $stored) => Crypt::decryptString($stored), fn (string $stored) => ! $this->isEncrypted($stored));

        Schema::table('employee_information', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                $table->string($column)->nullable()->change();
            }
        });
    }

    /**
     * @param  callable(string): string  $transform  turns one stored value into the new one
     * @param  callable(string): bool  $alreadyDone  true when the value is already in the target form
     */
    private function convert(callable $transform, callable $alreadyDone): void
    {
        DB::table('employee_information')
            ->orderBy('id')
            ->select(array_merge(['id'], self::COLUMNS))
            ->chunkById(200, function ($rows) use ($transform, $alreadyDone) {
                foreach ($rows as $row) {
                    $changes = [];

                    foreach (self::COLUMNS as $column) {
                        $value = $row->{$column};

                        // Empty stays empty: nothing to protect
                        if ($value === null || $value === '') {
                            continue;
                        }

                        if (! $alreadyDone((string) $value)) {
                            $changes[$column] = $transform((string) $value);
                        }
                    }

                    if ($changes !== []) {
                        DB::table('employee_information')->where('id', $row->id)->update($changes);
                    }
                }
            });
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};