<?php

declare(strict_types=1);

namespace Tests\Database\Cart;

use CodeIgniter\I18n\Time;
use CodeIgniter\Test\StreamFilterTrait;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * @internal
 */
final class PruneCartsCommandTest extends DatabaseTestCase
{
    use CartFixtures;
    use StreamFilterTrait;

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testPrunesOldCartsAndReports(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $old = (new CartService())->create();

        Time::setTestNow('2026-02-01 10:00:00');
        $recent = (new CartService())->create();

        Time::setTestNow('2026-04-15 10:00:00');
        command('cart:prune');

        $this->assertStringContainsString(lang('Cart.prune.done', [1, 90]), $this->getStreamFilterBuffer());
        $this->dontSeeInDatabase('carts', ['id' => $old->id]);
        $this->seeInDatabase('carts', ['id' => $recent->id]);
    }

    public function testDaysOption(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        (new CartService())->create();

        Time::setTestNow('2026-01-20 10:00:00');
        command('cart:prune --days 10');

        $this->assertStringContainsString(lang('Cart.prune.done', [1, 10]), $this->getStreamFilterBuffer());
        $this->seeNumRecords(0, 'carts', []);
    }

    public function testRefusesInvalidDays(): void
    {
        (new CartService())->create();

        command('cart:prune --days abc');

        $this->assertStringContainsString(lang('Cart.prune.invalidDays'), $this->getStreamFilterBuffer());
        $this->seeNumRecords(1, 'carts', []);
    }
}
