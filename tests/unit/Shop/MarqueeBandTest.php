<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shop\ViewModels\MarqueeBand;

/**
 * @internal
 */
final class MarqueeBandTest extends CIUnitTestCase
{
    public function testOneShortItemIsRepeatedUntilTheTrackIsWideEnough(): void
    {
        $repeats = MarqueeBand::repeats([['label' => 'Home', 'url' => null]]);

        $this->assertGreaterThanOrEqual(15, $repeats);
        $this->assertLessThan(30, $repeats);
    }

    public function testALongBandIsNotRepeated(): void
    {
        $items = array_map(static fn (int $n): array => ['label' => 'Category number ' . $n, 'url' => null], range(1, 12));

        $this->assertSame(1, MarqueeBand::repeats($items));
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
