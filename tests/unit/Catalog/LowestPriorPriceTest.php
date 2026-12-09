<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use DateTimeImmutable;
use IgniterShop\Catalog\Libraries\LowestPriorPrice;
use InvalidArgumentException;

/**
 * @internal
 */
final class LowestPriorPriceTest extends CIUnitTestCase
{
    private DateTimeImmutable $discountStart;

    protected function setUp(): void
    {
        parent::setUp();

        $this->discountStart = new DateTimeImmutable('2026-06-01 10:00:00');
    }

    public function testNoHistoryHasNoPriorPrice(): void
    {
        $this->assertNull(LowestPriorPrice::find([], $this->discountStart));
    }

    public function testPriceUnchangedForMonthsIsThePriorPrice(): void
    {
        $history = [
            $this->entry(2000, '2026-01-01 00:00:00'),
        ];

        $this->assertSame(2000, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testLowestInsideTheWindowWins(): void
    {
        $history = [
            $this->entry(2000, '2026-01-01 00:00:00'),
            $this->entry(1800, '2026-05-10 00:00:00'),
            $this->entry(2200, '2026-05-20 00:00:00'),
        ];

        $this->assertSame(1800, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testPriceInForceWhenTheWindowOpensCounts(): void
    {
        // 1500 started long before the window and was still in force when it
        // opened on 2026-05-02 10:00; it was then raised.
        $history = [
            $this->entry(1500, '2026-03-01 00:00:00'),
            $this->entry(2500, '2026-05-15 00:00:00'),
        ];

        $this->assertSame(1500, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testPriceReplacedBeforeTheWindowDoesNotCount(): void
    {
        $history = [
            $this->entry(900, '2026-02-01 00:00:00'),
            $this->entry(2000, '2026-03-01 00:00:00'),
            $this->entry(2100, '2026-05-15 00:00:00'),
        ];

        $this->assertSame(2000, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testDiscountItselfIsNotPartOfItsOwnPriorPrice(): void
    {
        $history = [
            $this->entry(2000, '2026-04-01 00:00:00'),
            $this->entry(1000, '2026-06-01 10:00:00'),
        ];

        $this->assertSame(2000, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testLaterPricesAreIgnored(): void
    {
        $history = [
            $this->entry(2000, '2026-04-01 00:00:00'),
            $this->entry(500, '2026-07-01 00:00:00'),
        ];

        $this->assertSame(2000, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testEntryExactlyAtWindowStartIsTheOneInForce(): void
    {
        $history = [
            $this->entry(800, '2026-04-01 00:00:00'),
            $this->entry(1900, '2026-05-02 10:00:00'),
        ];

        $this->assertSame(1900, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testEntryJustInsideTheWindowCounts(): void
    {
        $history = [
            $this->entry(2000, '2026-04-01 00:00:00'),
            $this->entry(1200, '2026-05-02 10:00:01'),
            $this->entry(2000, '2026-05-02 11:00:00'),
        ];

        $this->assertSame(1200, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testOrderOfHistoryDoesNotMatter(): void
    {
        $history = [
            $this->entry(2100, '2026-05-15 00:00:00'),
            $this->entry(2000, '2026-03-01 00:00:00'),
            $this->entry(900, '2026-02-01 00:00:00'),
        ];

        $this->assertSame(2000, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testProductLaunchedInsideTheWindow(): void
    {
        $history = [
            $this->entry(3000, '2026-05-25 00:00:00'),
        ];

        $this->assertSame(3000, LowestPriorPrice::find($history, $this->discountStart));
    }

    public function testCustomWindowLength(): void
    {
        $history = [
            $this->entry(1000, '2026-04-01 00:00:00'),
            $this->entry(2000, '2026-05-25 00:00:00'),
        ];

        $this->assertSame(2000, LowestPriorPrice::find($history, $this->discountStart, 7));
        $this->assertSame(1000, LowestPriorPrice::find($history, $this->discountStart, 60));
    }

    public function testWindowMustBePositive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LowestPriorPrice::find([], $this->discountStart, 0);
    }

    /**
     * @return array{price_gross: int, valid_from: DateTimeImmutable}
     */
    private function entry(int $price, string $validFrom): array
    {
        return ['price_gross' => $price, 'valid_from' => new DateTimeImmutable($validFrom)];
    }
}
