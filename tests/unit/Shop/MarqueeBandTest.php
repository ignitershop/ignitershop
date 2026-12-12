<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shop\ViewModels\MarqueeBand;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class MarqueeBandTest extends CIUnitTestCase
{
    public function testOneShortItemIsRepeatedUntilTheTrackIsWideEnough(): void
    {
        $repeats = MarqueeBand::repeats([['label' => 'Home', 'url' => null]]);

        $this->assertGreaterThanOrEqual(30, $repeats);
        $this->assertLessThan(50, $repeats);
    }

    public function testALongBandIsNotRepeated(): void
    {
        $items = array_map(static fn (int $n): array => ['label' => 'Category number ' . $n, 'url' => null], range(1, 40));

        $this->assertSame(1, MarqueeBand::repeats($items));
    }

    /**
     * @param list<array{label: string, url: string|null}> $items
     */
    #[DataProvider('provideTheTrackIsAlwaysWideEnough')]
    public function testTheTrackIsAlwaysWideEnough(array $items): void
    {
        $repeats = MarqueeBand::repeats($items);

        $this->assertGreaterThanOrEqual(1, $repeats);
        $this->assertGreaterThanOrEqual(MarqueeBand::MIN_WIDTH, $repeats * MarqueeBand::width($items));
    }

    /**
     * @return iterable<string, array{list<array{label: string, url: string|null}>}>
     */
    public static function provideTheTrackIsAlwaysWideEnough(): iterable
    {
        yield 'a single letter' => [[['label' => 'A', 'url' => null]]];

        yield 'CJK' => [[['label' => '玩具', 'url' => null], ['label' => '書籍', 'url' => null]]];

        yield 'many items' => [array_map(static fn (int $n): array => ['label' => 'Item ' . $n, 'url' => null], range(1, 60))];

        yield 'a long label' => [[['label' => str_repeat('Long ', 40), 'url' => null]]];
    }

    public function testNoItemsMeansOneRepeat(): void
    {
        $this->assertSame(1, MarqueeBand::repeats([]));
    }

    public function testMoreItemsNeverNeedMoreRepeats(): void
    {
        $one = MarqueeBand::repeats([['label' => 'Toys', 'url' => null]]);
        $two = MarqueeBand::repeats([['label' => 'Toys', 'url' => null], ['label' => 'Books', 'url' => null]]);

        $this->assertLessThanOrEqual($one, $two);
    }
}
