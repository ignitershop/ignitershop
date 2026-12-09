<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Catalog\Libraries\PriceAdjustment;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class PriceAdjustmentTest extends CIUnitTestCase
{
    #[DataProvider('provideApply')]
    public function testApply(string $direction, string $unit, string $value, int $price, int $expected): void
    {
        $this->assertSame($expected, PriceAdjustment::fromInput($direction, $unit, $value)->apply($price));
    }

    /**
     * @return iterable<string, array{string, string, string, int, int}>
     */
    public static function provideApply(): iterable
    {
        yield 'ten percent up' => ['increase', 'percent', '10', 2490, 2739];

        yield 'rounds half up' => ['increase', 'percent', '10', 2495, 2745];

        yield 'fractional percent' => ['decrease', 'percent', '12,5', 1000, 875];

        yield 'percent down rounds' => ['decrease', 'percent', '33', 999, 669];

        yield 'amount up' => ['increase', 'amount', '1,50', 2490, 2640];

        yield 'amount down' => ['decrease', 'amount', '5', 2490, 1990];

        yield 'never below a cent' => ['decrease', 'amount', '100', 2490, 1];

        yield 'percent down to a cent' => ['decrease', 'percent', '99,99', 5, 1];
    }

    public function testNeverAboveTheLargestPrice(): void
    {
        $this->assertSame(Money::MAX_CENTS, PriceAdjustment::fromInput('increase', 'percent', '1000')->apply(Money::MAX_CENTS - 10));
    }

    #[DataProvider('provideInvalidInputIsRefused')]
    public function testInvalidInputIsRefused(string $direction, string $unit, string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        PriceAdjustment::fromInput($direction, $unit, $value);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideInvalidInputIsRefused(): iterable
    {
        yield 'zero' => ['increase', 'percent', '0'];

        yield 'not a number' => ['increase', 'amount', 'abc'];

        yield 'negative' => ['increase', 'amount', '-5'];

        yield 'hundred percent down' => ['decrease', 'percent', '100'];

        yield 'too much up' => ['increase', 'percent', '1000,01'];

        yield 'unknown unit' => ['increase', 'pieces', '5'];

        yield 'unknown direction' => ['sideways', 'percent', '5'];
    }
}
