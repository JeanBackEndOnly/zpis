<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one employee is paid (step P1): pay frequency, payment method, bank details, tax setting,
 * which contributions apply, and the separation date.
 *
 * The salary itself is NOT here: it is the history in employment_details, changed by Admin and HR
 * from the employee profile. The government ID numbers are in employee_information.
 *
 * The account number is encrypted at rest and never sent in API responses (it is "hidden").
 * Show it with maskedAccountNumber().
 */
class EmployeePayProfile extends Model
{
    public const FREQUENCY_SEMI_MONTHLY = 'semi_monthly';
    public const FREQUENCY_MONTHLY      = 'monthly';
    public const FREQUENCY_WEEKLY       = 'weekly';

    public const FREQUENCIES = [
        self::FREQUENCY_SEMI_MONTHLY => 'Semi-monthly (twice a month)',
        self::FREQUENCY_MONTHLY      => 'Monthly',
        self::FREQUENCY_WEEKLY       => 'Weekly',
    ];

    public const METHOD_CASH = 'cash';
    public const METHOD_BANK = 'bank';

    public const METHODS = [
        self::METHOD_CASH => 'Cash',
        self::METHOD_BANK => 'Bank transfer',
    ];

    public const TAX_WITHHOLDING = 'withholding';
    public const TAX_EXEMPT      = 'exempt';

    public const TAX_SETTINGS = [
        self::TAX_WITHHOLDING => 'Withholding tax applies',
        self::TAX_EXEMPT      => 'Exempt from withholding tax',
    ];

    protected $table = 'employee_pay_profiles';

    // The values a profile starts with (same as the migration)
    protected $attributes = [
        'pay_frequency'         => self::FREQUENCY_SEMI_MONTHLY,
        'payment_method'        => self::METHOD_CASH,
        'tax_setting'           => self::TAX_WITHHOLDING,
        'sss_applicable'        => true,
        'philhealth_applicable' => true,
        'pagibig_applicable'    => true,
    ];

    protected $fillable = [
        'employee_id',
        'pay_frequency',
        'payment_method',
        'bank_name',
        'account_number',
        'tax_setting',
        'sss_applicable',
        'philhealth_applicable',
        'pagibig_applicable',
        'separation_date',
        'updated_by',
    ];

    protected $hidden = ['account_number'];

    protected function casts(): array
    {
        return [
            'account_number'        => 'encrypted',
            'sss_applicable'        => 'boolean',
            'philhealth_applicable' => 'boolean',
            'pagibig_applicable'    => 'boolean',
            'separation_date'       => 'date:Y-m-d',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeInformation::class, 'employee_id');
    }

    public function updater(): BelongsTo
    {
        // withTrashed: the name still shows if that account was archived later
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public function isBank(): bool
    {
        return $this->payment_method === self::METHOD_BANK;
    }

    public function hasAccountNumber(): bool
    {
        return trim((string) $this->account_number) !== '';
    }

    /** "1234567890" -> "••••••7890". Only the last four characters are shown. */
    public function maskedAccountNumber(): ?string
    {
        return self::mask($this->account_number);
    }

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
}