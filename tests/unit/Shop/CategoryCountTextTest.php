<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The product count next to a category heading is read out by screen readers.
 *
 * @internal
 */
final class CategoryCountTextTest extends CIUnitTestCase
{
    #[DataProvider('provideCountAgreesWithTheNoun')]
    public function testCountAgreesWithTheNoun(string $locale, int $count, string $expected): void
    {
        $this->assertSame($expected, lang('Shop.category.productsCount', [$count], $locale));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function provideCountAgreesWithTheNoun(): iterable
    {
        yield 'sk one' => ['sk', 1, '1 produkt'];

        yield 'sk few' => ['sk', 2, '2 produkty'];

        yield 'sk four' => ['sk', 4, '4 produkty'];

        yield 'sk many' => ['sk', 5, '5 produktov'];

        yield 'sk teen' => ['sk', 12, '12 produktov'];

        yield 'en one' => ['en', 1, '1 product'];

        yield 'en other' => ['en', 2, '2 products'];
    }
}
