<?php

namespace Tests\Feature\Security;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Payroll step X3: the migration that encrypts the government ID numbers already saved.
 * Uses the in-memory SQLite database of phpunit.xml with a small copy of the employee_information columns.
 */
class EncryptGovernmentIdsMigrationTest extends TestCase
{
    private const COLUMNS = ['sss_no', 'philhealth_no', 'pagibig_no', 'tin_no'];

    private function migration(): Migration
    {
        return require database_path('migrations/2026_11_06_000001_encrypt_government_id_numbers.php');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('employee_information', function ($table) {
            $table->id();
            foreach (self::COLUMNS as $column) {
                $table->string($column)->nullable();
            }
        });

        DB::table('employee_information')->insert([
            ['id' => 1, 'sss_no' => '33-1234567-8', 'philhealth_no' => '12-345678901-2', 'pagibig_no' => '1234-5678-9012', 'tin_no' => '123-456-789'],
            ['id' => 2, 'sss_no' => null, 'philhealth_no' => '', 'pagibig_no' => null, 'tin_no' => null],
        ]);
    }

    public function test_saved_numbers_are_encrypted_and_still_readable(): void
    {
        $this->migration()->up();

        $row = DB::table('employee_information')->find(1);

        foreach ([
            'sss_no' => '33-1234567-8', 'philhealth_no' => '12-345678901-2',
            'pagibig_no' => '1234-5678-9012', 'tin_no' => '123-456-789',
        ] as $column => $plain) {
            $this->assertNotSame($plain, $row->{$column}, "{$column} is still plain text.");
            $this->assertSame($plain, Crypt::decryptString($row->{$column}));
        }
    }

    public function test_empty_numbers_stay_empty(): void
    {
        $this->migration()->up();

        $row = DB::table('employee_information')->find(2);

        $this->assertNull($row->sss_no);
        $this->assertSame('', $row->philhealth_no);
        $this->assertNull($row->tin_no);
    }

    public function test_running_it_twice_does_not_encrypt_twice(): void
    {
        $this->migration()->up();
        $first = DB::table('employee_information')->find(1)->sss_no;

        $this->migration()->up();
        $second = DB::table('employee_information')->find(1)->sss_no;

        $this->assertSame($first, $second);
        $this->assertSame('33-1234567-8', Crypt::decryptString($second));
    }

    public function test_the_columns_can_hold_the_longer_encrypted_text(): void
    {
        $this->migration()->up();

        $long = str_repeat('9', 30); // the longest number the forms accept (max:30)
        DB::table('employee_information')->where('id', 2)->update(['sss_no' => Crypt::encryptString($long)]);

        $this->assertSame($long, Crypt::decryptString(DB::table('employee_information')->find(2)->sss_no));
    }

    public function test_down_gives_the_plain_numbers_back(): void
    {
        $this->migration()->up();
        $this->migration()->down();

        $row = DB::table('employee_information')->find(1);

        $this->assertSame('33-1234567-8', $row->sss_no);
        $this->assertSame('123-456-789', $row->tin_no);
    }
}