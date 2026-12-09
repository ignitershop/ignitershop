<?php

declare(strict_types=1);

namespace Tests\Unit\Shipping;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shipping\Data\CartSummary;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class CartSummaryTest extends CIUnitTestCase
{
    #[DataProvider('provideRejectsInvalidValues')]
    public function testRejectsInvalidValues(int $subtotal, int $weight, int $count, ?string $country): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CartSummary($subtotal, $weight, $count, $country);
    }

    /**
     * @return iterable<string, array{int, int, int, string|null}>
     */
    public static function provideRejectsInvalidValues(): iterable
    {
        yield 'negative subtotal' => [-1, 0, 0, null];

        yield 'negative weight' => [0, -1, 0, null];

        yield 'negative count' => [0, 0, -1, null];

        yield 'lower-case country' => [0, 0, 0, 'sk'];

        yield 'long country' => [0, 0, 0, 'SVK'];
    }
}
