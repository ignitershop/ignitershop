<?php

declare(strict_types=1);

namespace Tests\Unit\Shipping;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shipping\Data\FreeShippingProgress;
use IgniterShop\Shipping\Data\ShippingQuote;

/**
 * @internal
 */
final class FreeShippingProgressTest extends CIUnitTestCase
{
    public function testUsesTheLowestThresholdOfTheOfferedMethods(): void
    {
        $progress = FreeShippingProgress::fromQuotes([
            $this->quote('courier', 490, 8000),
            $this->quote('pickup', 0, null),
            $this->quote('parcel_locker', 390, 6000),
        ], 4760);

        $this->assertInstanceOf(FreeShippingProgress::class, $progress);
        $this->assertSame(6000, $progress->thresholdGross);
        $this->assertSame(1240, $progress->remainingGross());
        $this->assertFalse($progress->isReached());
        $this->assertSame(79, $progress->percent());
    }

    public function testReachedAtTheThreshold(): void
    {
        $progress = FreeShippingProgress::fromQuotes([$this->quote('courier', 0, 6000)], 6000);

        $this->assertInstanceOf(FreeShippingProgress::class, $progress);
        $this->assertTrue($progress->isReached());
        $this->assertSame(0, $progress->remainingGross());
        $this->assertSame(100, $progress->percent());

        $above = FreeShippingProgress::fromQuotes([$this->quote('courier', 0, 6000)], 9000);
        $this->assertSame(100, $above?->percent());
    }

    public function testNoneWithoutAThreshold(): void
    {
        $this->assertNull(FreeShippingProgress::fromQuotes([], 1000));
        $this->assertNull(FreeShippingProgress::fromQuotes([$this->quote('pickup', 0, null), $this->quote('courier', 490, 0)], 1000));
    }

    private function quote(string $code, int $price, ?int $freeFrom): ShippingQuote
    {
        return new ShippingQuote($code, ucfirst($code), null, $price, true, $freeFrom);
    }
}
