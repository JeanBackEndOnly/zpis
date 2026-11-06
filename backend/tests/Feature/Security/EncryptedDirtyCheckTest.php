<?php

namespace Tests\Feature\Security;

use App\Models\EmployeeInformation;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Payroll step X3: an encrypted number looks different every time it is encrypted. Saving the SAME number again
 * must not count as a change (the account screens say "No changes were made" and the audit log stays quiet).
 */
class EncryptedDirtyCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('employee_information', function ($table) {
            $table->id();
            foreach (['sss_no', 'philhealth_no', 'pagibig_no', 'tin_no'] as $c) {
                $table->text($c)->nullable();
            }
            $table->string('street')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Straight into the table (the model's create observer grants leave credits, which is not what is tested here)
        DB::table('employee_information')->insert([
            'id'     => 1,
            'sss_no' => Crypt::encryptString('33-1234567-8'),
            'street' => 'Mabini',
        ]);
    }

    public function test_the_same_number_is_not_a_change(): void
    {
        $e = EmployeeInformation::query()->find(1);
        $e->fill(['sss_no' => '33-1234567-8', 'street' => 'Mabini']);

        $this->assertSame([], $e->getDirty());
    }

    public function test_a_different_number_is_a_change_and_is_saved_encrypted(): void
    {
        $e = EmployeeInformation::query()->find(1);
        $e->fill(['sss_no' => '99-9999999-9']);

        $this->assertArrayHasKey('sss_no', $e->getDirty());

        $e->save();

        $raw = DB::table('employee_information')->find(1)->sss_no;
        $this->assertStringNotContainsString('9999999', $raw);
        $this->assertSame('99-9999999-9', EmployeeInformation::query()->find(1)->sss_no);
    }
}