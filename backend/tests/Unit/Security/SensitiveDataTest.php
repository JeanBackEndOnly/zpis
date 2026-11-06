<?php

namespace Tests\Unit\Security;

use App\Support\Payroll\PayrollAudit;
use App\Support\SensitiveData;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Payroll step X3: what is never written to a log or an audit row. No database. */
class SensitiveDataTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function sensitiveKeys(): array
    {
        $keys = [
            'sss_no', 'philhealth_no', 'pagibig_no', 'tin_no',               // the real columns
            'sss_number', 'philhealth_number', 'pagibig_number', 'tin_number', // long spellings
            'account_number', 'new_account_number', 'bank_account',
            'password', 'password_confirmation', 'api_token', 'client_secret',
        ];

        return array_combine($keys, array_map(fn ($k) => [$k], $keys));
    }

    #[DataProvider('sensitiveKeys')]
    public function test_sensitive_keys_are_recognised(string $key): void
    {
        $this->assertTrue(SensitiveData::isSensitive($key));
        $this->assertTrue(SensitiveData::isSensitive(strtoupper($key)), 'The check ignores upper and lower case.');
    }

    public function test_ordinary_keys_are_not_hidden(): void
    {
        foreach (['basic_salary', 'bank_name', 'payment_method', 'sss_applicable', 'department_id', 'tax_setting'] as $key) {
            $this->assertFalse(SensitiveData::isSensitive($key), $key);
        }
    }

    public function test_every_government_id_column_is_covered_by_the_list(): void
    {
        foreach (SensitiveData::GOVERNMENT_ID_COLUMNS as $column) {
            $this->assertTrue(SensitiveData::isSensitive($column), "{$column} must never reach a log.");
        }
    }

    public function test_redact_hides_the_value_but_keeps_the_key(): void
    {
        $clean = SensitiveData::redact([
            'sss_no'      => '33-1234567-8',
            'tin_no'      => '123-456-789',
            'street'      => 'Mabini St',
            'nested'      => ['account_number' => '0011223344', 'note' => 'ok'],
        ]);

        $this->assertSame('[hidden]', $clean['sss_no']);
        $this->assertSame('[hidden]', $clean['tin_no']);
        $this->assertSame('Mabini St', $clean['street']);
        $this->assertSame('[hidden]', $clean['nested']['account_number']);
        $this->assertSame('ok', $clean['nested']['note']);
        $this->assertStringNotContainsString('1234567', json_encode($clean));
    }

    public function test_redact_keeps_null_and_empty(): void
    {
        $this->assertNull(SensitiveData::redact(null));
        $this->assertSame([], SensitiveData::redact([]));
    }

    public function test_the_payroll_audit_uses_the_same_list(): void
    {
        // The old payroll list had "sss_number" but the column is "sss_no", so IDs slipped through. Never again.
        $masked = PayrollAudit::mask(['sss_no' => '33-1234567-8', 'philhealth_no' => '12-345678901-2', 'basic_salary' => '15000.00']);

        $this->assertSame('[hidden]', $masked['sss_no']);
        $this->assertSame('[hidden]', $masked['philhealth_no']);
        $this->assertSame('15000.00', $masked['basic_salary']);
    }

    public function test_mask_shows_only_the_last_four_characters(): void
    {
        $this->assertSame('••••••••67-8', SensitiveData::mask('33-1234567-8'));
        $this->assertSame('••••', SensitiveData::mask('1234'));
        $this->assertSame('••', SensitiveData::mask('12'));
        $this->assertNull(SensitiveData::mask(null));
        $this->assertNull(SensitiveData::mask('   '));
    }
}