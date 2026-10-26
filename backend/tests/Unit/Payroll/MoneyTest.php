<?php

namespace Tests\Unit\Payroll;

use App\Support\Payroll\Money;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_rounds_to_two_decimals_half_up(): void
    {
        $this->assertSame('1.01', Money::round('1.005'));
        $this->assertSame('1.00', Money::round('1.004'));
        $this->assertSame('2.68', Money::round('2.675'));
        $this->assertSame('10.00', Money::round(10));
        $this->assertSame('10.50', Money::round(10.5));
        $this->assertSame('0.00', Money::round(null));
        $this->assertSame('0.00', Money::round(''));
    }

    public function test_negative_amounts_round_away_from_zero(): void
    {
        $this->assertSame('-2.68', Money::round('-2.675'));
        $this->assertSame('-2.50', Money::sub('10.00', '12.50'));
    }

    public function test_adding_has_no_float_drift(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('3.30', Money::sum(['1.10', '1.10', '1.10']));
        $this->assertSame('0.00', Money::sum([]));
    }

    public function test_multiply_divide_and_percent(): void
    {
        $this->assertSame('1250.00', Money::mul('1000.00', '1.25'));
        $this->assertSame('384.62', Money::div('10000.00', 26));
        $this->assertSame('0.00', Money::div('10000.00', 0));
        $this->assertSame('900.00', Money::percent('20000.00', 4.5));
    }

    public function test_compare_and_floor_at_zero(): void
    {
        $this->assertSame(1, Money::compare('2.00', '1.99'));
        $this->assertSame(0, Money::compare('2.00', 2));
        $this->assertTrue(Money::equals('5', '5.00'));
        $this->assertTrue(Money::isNegative('-0.01'));
        $this->assertTrue(Money::isZero('0.00'));
        $this->assertSame('0.00', Money::floorZero('-5'));
        $this->assertSame('5.00', Money::floorZero('5'));
        $this->assertSame('3.00', Money::min('3', '4'));
        $this->assertSame('4.00', Money::max('3', '4'));
    }

    public function test_format_for_screens(): void
    {
        $this->assertSame('1,234,567.80', Money::format('1234567.8'));
        $this->assertSame('-1,000.00', Money::format(-1000));
    }
}