<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The one list of fields that must never be written to a log, an audit row or an API response in full
 * (payroll step X3: security hardening).
 *
 * Sensitive fields:
 *  - bank account numbers
 *  - government ID numbers: SSS, PhilHealth, Pag-IBIG, TIN
 *  - passwords, tokens and secrets
 *
 * A key is sensitive when it CONTAINS one of the words in KEYS (so "new_account_number" is caught too).
 */
final class SensitiveData
{
    public const HIDDEN = '[hidden]';

    /** @var array<int, string> */
    public const KEYS = [
        'password', 'token', 'secret',
        'account_number', 'bank_account',
        // The real column names (employee_information) ...
        'sss_no', 'philhealth_no', 'pagibig_no', 'tin_no',
        // ... and the long spellings used in forms and exports
        'sss_number', 'philhealth_number', 'pagibig_number', 'tin_number',
    ];

    /** The government ID columns of employee_information. They are stored encrypted. */
    public const GOVERNMENT_ID_COLUMNS = ['sss_no', 'philhealth_no', 'pagibig_no', 'tin_no'];

    private function __construct()
    {
    }

    public static function isSensitive(string $key): bool
    {
        $key = strtolower($key);

        foreach (self::KEYS as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the same array with every sensitive value replaced by "[hidden]" (nested arrays included).
     * The key stays, so a log still shows THAT the field changed, just not its value.
     *
     * @param  array<string|int, mixed>|null  $values
     * @return array<string|int, mixed>|null
     */
    public static function redact(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $clean = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                $clean[$key] = self::HIDDEN;
            } elseif (is_array($value)) {
                $clean[$key] = self::redact($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /** Only the last four characters stay visible: "33-1234567-8" -> "••••••••67-8". */
    public static function mask(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $length = mb_strlen($value);

        return $length <= 4
            ? str_repeat('•', $length)
            : str_repeat('•', $length - 4) . mb_substr($value, -4);
    }

    /** Short text for a log line: never longer than $limit characters. */
    public static function shorten(string $value, int $limit = 500): string
    {
        return Str::limit($value, $limit);
    }
}