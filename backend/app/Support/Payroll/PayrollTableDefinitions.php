<?php

namespace App\Support\Payroll;

use App\Models\ContributionTable;
use App\Models\DeductionType;
use App\Models\EarningType;
use App\Models\RateTable;
use App\Models\TaxTable;
use InvalidArgumentException;

/**
 * The payroll tables Admin maintains (step A3), by the name used in the URL:
 *   /admin/payroll-tables/{table}
 *
 *   model   the Eloquent model
 *   label   what one row is called in the audit log
 *   fields  the columns a person can set (everything else is filled in by the system)
 *   dated   true when the amounts are used by the computation: a row an approved period could have used
 *           is frozen (it can only be retired), and no new row can start inside an approved period
 */
final class PayrollTableDefinitions
{
    public const CONTRIBUTION = 'contribution-tables';
    public const TAX          = 'tax-tables';
    public const RATE         = 'rate-tables';
    public const DEDUCTION    = 'deduction-types';
    public const EARNING      = 'earning-types';

    private function __construct()
    {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            self::CONTRIBUTION => [
                'model'  => ContributionTable::class,
                'label'  => 'Contribution bracket',
                'dated'  => true,
                'fields' => [
                    'agency', 'bracket_min', 'bracket_max', 'calc_type',
                    'employee_share', 'employer_share', 'effective_from', 'effective_to',
                ],
            ],
            self::TAX => [
                'model'  => TaxTable::class,
                'label'  => 'Tax bracket',
                'dated'  => true,
                'fields' => [
                    'period_type', 'bracket_min', 'bracket_max', 'base_tax', 'rate_on_excess',
                    'effective_from', 'effective_to',
                ],
            ],
            self::RATE => [
                'model'  => RateTable::class,
                'label'  => 'Pay multiplier',
                'dated'  => true,
                'fields' => ['day_type', 'component', 'multiplier', 'effective_from', 'effective_to'],
            ],
            self::DEDUCTION => [
                'model'  => DeductionType::class,
                'label'  => 'Deduction type',
                'dated'  => false,
                'fields' => ['name', 'priority', 'is_loan', 'has_balance', 'effective_from', 'effective_to'],
            ],
            self::EARNING => [
                'model'  => EarningType::class,
                'label'  => 'Earning type',
                'dated'  => false,
                'fields' => ['name', 'taxable', 'recurring', 'effective_from', 'effective_to'],
            ],
        ];
    }

    /** @return array<int, string> */
    public static function slugs(): array
    {
        return array_keys(self::all());
    }

    public static function has(string $slug): bool
    {
        return array_key_exists($slug, self::all());
    }

    /** @return array<string, mixed> */
    public static function get(string $slug): array
    {
        $all = self::all();

        if (! isset($all[$slug])) {
            throw new InvalidArgumentException("\"{$slug}\" is not a payroll table.");
        }

        return $all[$slug];
    }

    /** @return class-string<\Illuminate\Database\Eloquent\Model> */
    public static function model(string $slug): string
    {
        return self::get($slug)['model'];
    }

    /** The slugs as a route pattern: contribution-tables|tax-tables|... */
    public static function routePattern(): string
    {
        return implode('|', self::slugs());
    }
}