<?php

declare(strict_types=1);

namespace Tests\Unit\Shipping;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shipping\Libraries\Weight;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class WeightTest extends CIUnitTestCase
{
    #[DataProvider('provideToGrams')]
    public function testToGrams(string $kilograms, int $grams): void
    {
        $this->assertTrue(Weight::isValidKilograms($kilograms));
        $this->assertSame($grams, Weight::toGrams($kilograms));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideToGrams(): iterable
    {
        yield 'whole' => ['30', 30000];

        yield 'comma' => ['31,5', 31500];

        yield 'dot' => ['0.25', 250];

        yield 'three decimals' => ['1,005', 1005];

        yield 'spaces' => [' 120 000 ', 120_000_000];

        yield 'zero' => ['0', 0];

        yield 'largest' => ['999999,999', 999_999_999];
    }

    #[DataProvider('provideRefusesInvalidWeights')]
    public function testRefusesInvalidWeights(string $kilograms): void
    {
        $this->assertFalse(Weight::isValidKilograms($kilograms));

        $this->expectException(InvalidArgumentException::class);
        Weight::toGrams($kilograms);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusesInvalidWeights(): iterable
    {
        yield 'four decimals' => ['1,2345'];

        yield 'negative' => ['-1'];

        yield 'text' => ['ťažké'];

        yield 'too large' => ['1000000'];

        yield 'empty' => [''];

        yield 'two separators' => ['1,5,0'];
    }

    public function testToKilogramsDropsTrailingZeros(): void
    {
        $this->assertSame('30', Weight::toKilograms(30000));
        $this->assertSame('31,5', Weight::toKilograms(31500));
        $this->assertSame('1,25', Weight::toKilograms(1250));
        $this->assertSame('0,005', Weight::toKilograms(5));
        $this->assertSame('1.005', Weight::toKilograms(1005, '.'));
        $this->assertSame('0', Weight::toKilograms(0));
    }
}
