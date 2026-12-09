<?php

declare(strict_types=1);

namespace Tests\Database\Cart;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\StreamFilterTrait;
use IgniterShop\Cart\Libraries\CartReminderMailer;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use Tests\Support\Cart\ReminderFixtures;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * @internal
 */
final class RemindCartsCommandTest extends DatabaseTestCase
{
    use CartFixtures;
    use ReminderFixtures;
    use ReturnsFixtures;
    use StreamFilterTrait;

    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->variantId = $this->makeVariant('CMD-1', 1000);
    }

    protected function tearDown(): void
    {
        Factories::reset('config');

        parent::tearDown();
    }

    public function testDoesNothingWhileDisabled(): void
    {
        $this->useReminderConfig(['enabled' => false]);
        $cart = $this->abandonedCart($this->variantId);

        command('cart:remind');

        $this->assertStringContainsString(lang('Cart.reminder.command.disabled'), $this->getStreamFilterBuffer());
        $this->assertSame(0, $this->freshCart((int) $cart->id)->reminder_count);
        $this->assertSame([], $this->queuedJobs(CartReminderMailer::JOB));
    }

    public function testDryRunListsTheCartsAndSendsNothing(): void
    {
        $this->useReminderConfig(['enabled' => false]);
        $cart = $this->abandonedCart($this->variantId);

        command('cart:remind --dry-run');

        $output = $this->getStreamFilterBuffer();
        $this->assertStringContainsString($cart->public_id, $output);
        $this->assertStringContainsString('j***@example.com', $output);
        $this->assertStringNotContainsString('jana@example.com', $output);
        $this->assertStringContainsString(lang('Cart.reminder.command.wouldSend', [1]), $output);
        $this->assertSame(0, $this->freshCart((int) $cart->id)->reminder_count);
        $this->assertSame([], $this->queuedJobs(CartReminderMailer::JOB));
    }

    public function testQueuesEachReminderOnce(): void
    {
        $this->useReminderConfig();
        $cart = $this->abandonedCart($this->variantId);

        command('cart:remind');
        command('cart:remind');

        $output = $this->getStreamFilterBuffer();
        $this->assertStringContainsString(lang('Cart.reminder.command.queued', [1]), $output);
        $this->assertStringContainsString(lang('Cart.reminder.command.queued', [0]), $output);
        $this->assertSame(1, $this->freshCart((int) $cart->id)->reminder_count);
        $this->assertSame([['cart_id' => $cart->id, 'number' => 1]], $this->queuedJobs(CartReminderMailer::JOB));
    }
}
