<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    /** @return array<string, array{string|int, string, bool, string}> */
    public static function cases(): array
    {
        return [
            'whole' => ['15000.00', 'TZS', false, 'TZS 15,000'],
            'int' => [20000, 'TZS', false, 'TZS 20,000'],
            'cents' => ['1234567.5', 'TZS', false, 'TZS 1,234,567.50'],
            'force cents' => ['100', 'TZS', true, 'TZS 100.00'],
            'zero' => ['0.00', 'TZS', false, 'TZS 0'],
            'negative' => ['-2500.00', 'TZS', false, '-TZS 2,500'],
            'large' => ['9999999999999999.99', 'TZS', false, 'TZS 9,999,999,999,999,999.99'],
        ];
    }

    #[DataProvider('cases')]
    public function test_formats_decimal_strings_without_float_rounding(string|int $amount, string $currency, bool $cents, string $expected): void
    {
        $this->assertSame($expected, Money::format($amount, $currency, $cents));
    }

    public function test_defaults_to_configured_currency(): void
    {
        $this->assertSame('TZS 1,000', Money::format('1000'));
    }

    public function test_rejects_invalid_amounts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::format('12.345');
    }
}
