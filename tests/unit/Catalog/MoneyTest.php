<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Catalog\Validation\CatalogRules;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class MoneyTest extends CIUnitTestCase
{
    #[DataProvider('provideToCents')]
    public function testToCents(string $euros, int $expected): void
    {
        $this->assertSame($expected, Money::toCents($euros));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function provideToCents(): iterable
    {
        return [
            'whole euros'          => ['24', 2400],
            'decimal comma'        => ['24,90', 2490],
            'decimal dot'          => ['24.90', 2490],
            'one decimal'          => ['24,9', 2490],
            'cents only'           => ['0,05', 5],
            'zero'                 => ['0', 0],
            'surrounding spaces'   => [' 12.50 ', 1250],
            'thousands with space' => ['1 249,00', 124900],
            'no-break space'       => ["1\u{00A0}249,00", 124900],
            'leading zeros'        => ['007,10', 710],
            // 0.29 * 100 is 28.999999999999996 as a float; strings get it right
            'float trap'     => ['0.29', 29],
            'float trap 2'   => ['19.99', 1999],
            'largest amount' => ['42949672.95', 4_294_967_295],
        ];
    }

    #[DataProvider('provideInvalidEurosAreRefused')]
    public function testInvalidEurosAreRefused(string $euros): void
    {
        $this->assertFalse(Money::isValidEuros($euros));

        $this->expectException(InvalidArgumentException::class);
        Money::toCents($euros);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideInvalidEurosAreRefused(): iterable
    {
        return [
            'empty'             => [''],
            'negative'          => ['-1,00'],
            'three decimals'    => ['1,005'],
            'two separators'    => ['1.249,00'],
            'letters'           => ['12 eur'],
            'exponent'          => ['1e3'],
            'trailing comma'    => ['12,'],
            'leading separator' => [',50'],
            'too large'         => ['42949672.96'],
            'far too large'     => ['99999999999999999999999'],
        ];
    }

    public function testToCentsOrNull(): void
    {
        $this->assertNull(Money::toCentsOrNull(null));
        $this->assertNull(Money::toCentsOrNull('  '));
        $this->assertSame(990, Money::toCentsOrNull('9,90'));
    }

    public function testToEurosWithADecimalPoint(): void
    {
        $this->assertSame('24.90', Money::toEuros(2490, '.'));
    }

    #[DataProvider('provideToEuros')]
    public function testToEuros(int $cents, string $expected): void
    {
        $this->assertSame($expected, Money::toEuros($cents));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function provideToEuros(): iterable
    {
        return [
            'zero'          => [0, '0,00'],
            'cents only'    => [5, '0,05'],
            'tens of cents' => [90, '0,90'],
            'whole'         => [2400, '24,00'],
            'large'         => [124990, '1249,90'],
        ];
    }

    public function testRoundTrip(): void
    {
        foreach ([0, 1, 29, 99, 100, 1999, 2490, 124900, Money::MAX_CENTS] as $cents) {
            $this->assertSame($cents, Money::toCents(Money::toEuros($cents)));
        }
    }

    public function testToEurosRefusesNegative(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::toEuros(-1);
    }

    public function testEurosValidationRule(): void
    {
        $rules = new CatalogRules();

        $this->assertTrue($rules->euros('24,90'));
        $this->assertFalse($rules->euros('24,999', $error));
        $this->assertSame(lang('Catalog.validation.money'), $error);
        $this->assertFalse($rules->euros());
    }
}
