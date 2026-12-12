<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class MoneyPlainTest extends TestCase
{
    #[DataProvider('provideItWritesAPlainNumberWithADot')]
    public function testItWritesAPlainNumberWithADot(int $cents, string $expected): void
    {
        helper('money');

        $this->assertSame($expected, money_plain($cents));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function provideItWritesAPlainNumberWithADot(): iterable
    {
        yield 'whole and cents' => [2750, '27.50'];

        yield 'zero in the tens' => [1005, '10.05'];

        yield 'below one unit' => [5, '0.05'];

        yield 'zero' => [0, '0.00'];

        yield 'thousands are not grouped' => [123456789, '1234567.89'];

        yield 'negative' => [-2750, '-27.50'];

        yield 'negative below one unit' => [-5, '-0.05'];
    }
}
