<?php

namespace Tests\Unit\Security;

use App\Models\EmployeeInformation;
use App\Models\EmployeePayProfile;
use App\Support\SensitiveData;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/**
 * Payroll step X3: field-level protection. Bank account and government ID numbers are encrypted in the
 * database (what the model hands to SQL is NOT the number) and never appear in JSON by accident.
 * No database: the model is only filled, never saved. APP_KEY comes from phpunit.xml.
 */
class EncryptedFieldsTest extends TestCase
{
    private function employee(): EmployeeInformation
    {
        $e = new EmployeeInformation();
        $e->sss_no        = '33-1234567-8';
        $e->philhealth_no = '12-345678901-2';
        $e->pagibig_no    = '1234-5678-9012';
        $e->tin_no        = '123-456-789';

        return $e;
    }

    public function test_government_ids_are_stored_encrypted(): void
    {
        $stored = $this->employee()->getAttributes();

        foreach ([
            'sss_no' => '33-1234567-8', 'philhealth_no' => '12-345678901-2',
            'pagibig_no' => '1234-5678-9012', 'tin_no' => '123-456-789',
        ] as $column => $plain) {
            $this->assertNotSame($plain, $stored[$column], "{$column} must not be stored as plain text.");
            $this->assertStringNotContainsString($plain, (string) $stored[$column]);
            $this->assertSame($plain, Crypt::decryptString($stored[$column]), "{$column} must decrypt to the number.");
        }
    }

    public function test_the_code_still_reads_the_real_number(): void
    {
        $e = $this->employee();

        $this->assertSame('33-1234567-8', $e->sss_no);
        $this->assertSame('123-456-789', $e->tin_no);
    }

    public function test_an_empty_number_stays_empty(): void
    {
        $e = new EmployeeInformation();
        $e->sss_no = null;

        $this->assertNull($e->sss_no);
        $this->assertNull($e->getAttributes()['sss_no']);
    }

    public function test_government_ids_are_left_out_of_json(): void
    {
        $json = json_encode($this->employee()->toArray());

        foreach (SensitiveData::GOVERNMENT_ID_COLUMNS as $column) {
            $this->assertStringNotContainsString("\"{$column}\"", $json);
        }
        $this->assertStringNotContainsString('1234567', $json);
    }

    public function test_admin_and_hr_edit_screens_can_show_them_on_purpose(): void
    {
        $array = $this->employee()->makeVisible(SensitiveData::GOVERNMENT_ID_COLUMNS)->toArray();

        $this->assertSame('33-1234567-8', $array['sss_no']);
        $this->assertSame('123-456-789', $array['tin_no']);
    }

    public function test_the_masked_version_shows_the_last_four_characters_only(): void
    {
        $e = $this->employee();

        $this->assertSame('••••••••67-8', $e->maskedGovernmentId('sss_no'));
        $this->assertSame('•••••••-789', $e->maskedGovernmentId('tin_no'));
        $this->assertNull($e->maskedGovernmentId('employment_id'), 'Only the four ID columns can be asked for.');
    }

    public function test_the_bank_account_number_is_encrypted_hidden_and_masked(): void
    {
        $p = new EmployeePayProfile();
        $p->account_number = '0011223344556';

        $this->assertNotSame('0011223344556', $p->getAttributes()['account_number']);
        $this->assertSame('0011223344556', Crypt::decryptString($p->getAttributes()['account_number']));
        $this->assertArrayNotHasKey('account_number', $p->toArray());
        $this->assertSame('•••••••••4556', $p->maskedAccountNumber());
    }

    public function test_the_two_masking_helpers_agree(): void
    {
        $this->assertSame(SensitiveData::mask('0011223344'), EmployeePayProfile::mask('0011223344'));
    }
}