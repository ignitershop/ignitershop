<?php

declare(strict_types=1);

namespace Tests\Unit\Tax;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Tax\Libraries\VatCalculator;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class VatCalculatorTest extends CIUnitTestCase
{
    #[DataProvider('provideVatFromGross')]
    public function testVatFromGross(int $gross, string $rate, int $expected): void
    {
        $this->assertSame($expected, VatCalculator::vatFromGross($gross, $rate));
    }

    /**
     * @return array<string, array{int, string, int}>
     */
    public static function provideVatFromGross(): iterable
    {
        return [
            'zero gross'                   => [0, '23.00', 0],
            'exact 23 %'                   => [1230, '23.00', 230],
            'exact 19 %'                   => [11900, '19.00', 1900],
            'exact 5 %'                    => [2100, '5.00', 100],
            '1 € at 23 % rounds up'        => [100, '23.00', 19],
            'one cent has no VAT'          => [1, '23.00', 0],
            'three cents round up'         => [3, '23.00', 1],
            'half rounds away from zero'   => [3, '20.00', 1],
            'another half'                 => [9, '20.00', 2],
            'just below half rounds down'  => [2, '20.00', 0],
            'zero rate'                    => [1999, '0.00', 0],
            'rate without decimals'        => [1230, '23', 230],
            'rate with one decimal'        => [10550, '5.5', 550],
            'typical shop price 23 %'      => [2499, '23.00', 467],
            'typical shop price 5 %'       => [799, '5.00', 38],
            'negative gross (credit note)' => [-100, '23.00', -19],
            'negative half rounds away'    => [-3, '20.00', -1],
            'large line total'             => [123_456_789, '23.00', 23_085_416],
            'max INT UNSIGNED gross'       => [4_294_967_295, '23.00', 803_123_966],
            'hundred percent is half'      => [2001, '100.00', 1001],
        ];
    }

    public function testIntegerRateIsAccepted(): void
    {
        $this->assertSame(230, VatCalculator::vatFromGross(1230, 23));
    }

    public function testNetIsGrossMinusVat(): void
    {
        $this->assertSame(1000, VatCalculator::netFromGross(1230, '23.00'));
        $this->assertSame(81, VatCalculator::netFromGross(100, '23.00'));
    }

    /**
     * Cross-check against bcmath for every amount up to 200 € and each
     * Slovak rate, so no float slips in anywhere.
     */
    public function testMatchesArbitraryPrecisionReference(): void
    {
        foreach (['23.00', '19.00', '5.00', '10.00', '20.00'] as $rate) {
            for ($gross = 0; $gross <= 20000; $gross++) {
                $exact = bcdiv(bcmul((string) $gross, $rate, 2), bcadd('100', $rate, 2), 6);
                // Half up for non-negative amounts.
                $expected = (int) bcadd($exact, '0.5', 0);

                $this->assertSame($expected, VatCalculator::vatFromGross($gross, $rate), "{$gross} at {$rate}");
            }
        }
    }

    #[DataProvider('provideToBasisPoints')]
    public function testToBasisPoints(int|string $rate, int $expected): void
    {
        $this->assertSame($expected, VatCalculator::toBasisPoints($rate));
    }

    /**
     * @return array<string, array{int|string, int}>
     */
    public static function provideToBasisPoints(): iterable
    {
        return [
            'two decimals' => ['23.00', 2300],
            'one decimal'  => ['5.5', 550],
            'no decimals'  => ['19', 1900],
            'int'          => [19, 1900],
            'zero'         => ['0', 0],
            'fraction'     => ['0.01', 1],
            'hundred'      => ['100.00', 10000],
        ];
    }

    #[DataProvider('provideInvalidRateIsRejected')]
    public function testInvalidRateIsRejected(string $rate): void
    {
        $this->expectException(InvalidArgumentException::class);

        VatCalculator::vatFromGross(100, $rate);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideInvalidRateIsRejected(): iterable
    {
        return [
            'negative'           => ['-1'],
            'three decimals'     => ['23.001'],
            'text'               => ['abc'],
            'empty'              => [''],
            'above hundred'      => ['100.01'],
            'exponent'           => ['1e2'],
            'comma decimal'      => ['23,00'],
            'surrounding spaces' => [' 23 '],
        ];
    }

    public function testOverflowIsRefusedRatherThanWrong(): void
    {
        $this->expectException(OverflowException::class);

        VatCalculator::vatFromGross(PHP_INT_MAX, '23.00');
    }

    public function testGrossFromNetRoundsHalfUp(): void
    {
        $this->assertSame(96, VatCalculator::grossFromNet(78, '23.00'));
        $this->assertSame(10, VatCalculator::grossFromNet(8, '23.00'));
        $this->assertSame(1230, VatCalculator::grossFromNet(1000, 23));
        $this->assertSame(105, VatCalculator::grossFromNet(100, '5.00'));
        $this->assertSame(0, VatCalculator::grossFromNet(0, '23.00'));
        // 0.5 cent up: 50 × 1.19 = 59.5
        $this->assertSame(60, VatCalculator::grossFromNet(50, '19.00'));
    }
}
