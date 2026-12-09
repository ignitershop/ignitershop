<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Orders\Services\UnpaidOrders;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;

/**
 * @internal
 */
final class UnpaidOrdersTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
    }

    public function testCancelsAnOldUnpaidPrepaymentOrderAndReturnsItsStock(): void
    {
        $variantId = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $order     = $this->placeOrder([$variantId => 5]);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 0]);
        $this->placedDaysAgo($order, 15);

        $changes  = [];
        $listener = static function (Order $order, ?Status $from = null, ?Status $to = null) use (&$changes): void {
            $changes[] = $from?->value . '>' . $to?->value;
        };
        Events::on('order.statusChanged', $listener);

        try {
            $result = $this->service(14)->release();
        } finally {
            Events::removeListener('order.statusChanged', $listener);
        }

        $this->assertSame(['cancelled' => 1, 'kept' => 0], $result);
        $this->assertSame(['pending>cancelled'], $changes);
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'cancelled', 'payment_status' => 'pending']);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 5]);
        $this->seeInDatabase('stock_movements', ['variant_id' => $variantId, 'change' => 5, 'reason' => 'order_cancelled', 'reference_id' => $order->id]);
        $this->seeInDatabase('order_status_history', ['order_id' => $order->id, 'from_status' => 'pending', 'to_status' => 'cancelled', 'user_id' => null]);
        $note = $this->grabFromDatabase('order_status_history', 'note', ['order_id' => $order->id, 'to_status' => 'cancelled']);
        $this->assertNotSame('', (string) $note);

        // Running again changes nothing.
        $this->assertSame(['cancelled' => 0, 'kept' => 0], $this->service(14)->release());
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 5]);
    }

    public function testCancelsAnOrderWithAFailedPayment(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        db_connect()->table('orders')->where('id', $order->id)->update(['payment_status' => 'failed']);
        $this->placedDaysAgo($order, 20);

        $this->assertSame(['cancelled' => 1, 'kept' => 0], $this->service(14)->release());
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'cancelled']);
    }

    public function testKeepsARecentUnpaidOrder(): void
    {
        $variantId = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $order     = $this->placeOrder([$variantId => 2]);
        $this->placedDaysAgo($order, 13);

        $this->assertSame(['cancelled' => 0, 'kept' => 0], $this->service(14)->release());
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 3]);
    }

    public function testKeepsCashOnDeliveryOrders(): void
    {
        $variantId = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $order     = $this->placeOrder([$variantId => 2], ['paymentMethodCode' => 'cash_on_delivery']);
        $this->placedDaysAgo($order, 60);

        $this->assertSame(['cancelled' => 0, 'kept' => 1], $this->service(14)->release());
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 3]);
    }

    public function testKeepsOrdersOfAMethodThatNoLongerExists(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        db_connect()->table('orders')->where('id', $order->id)->update(['payment_method_code' => 'gone']);
        $this->placedDaysAgo($order, 60);

        $this->assertSame(['cancelled' => 0, 'kept' => 1], $this->service(14)->release());
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);
    }

    public function testKeepsPaidAndProcessedOrders(): void
    {
        $variantId = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $status    = new OrderStatus();

        $paid = $this->placeOrder([$variantId => 1]);
        $status->markPaid($paid);
        $this->placedDaysAgo($paid, 60);

        $processing = $this->placeOrder([$variantId => 1]);
        $status->change($processing, Status::Processing);
        $this->placedDaysAgo($processing, 60);

        $this->assertSame(['cancelled' => 0, 'kept' => 0], $this->service(14)->release());
        $this->seeInDatabase('orders', ['id' => $paid->id, 'status' => 'pending', 'payment_status' => 'paid']);
        $this->seeInDatabase('orders', ['id' => $processing->id, 'status' => 'processing']);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 3]);
    }

    public function testCancelUnpaidLeavesAnOrderPaidMeanwhile(): void
    {
        $status = new OrderStatus();
        $order  = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $status->markPaid($order);

        // $order is the stale copy from before the payment.
        $this->assertNotInstanceOf(Order::class, $status->cancelUnpaid($order));
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending', 'payment_status' => 'paid']);
    }

    public function testNullOrZeroTurnsItOff(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->placedDaysAgo($order, 365);

        foreach ([null, 0] as $lifetime) {
            $service = $this->service($lifetime);

            $this->assertFalse($service->isEnabled());
            $this->assertSame(['cancelled' => 0, 'kept' => 0], $service->release());
        }

        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);
    }

    public function testCommandReleasesUnpaidOrders(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->placedDaysAgo($order, 30);

        command('orders:release-unpaid');

        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'cancelled']);
    }

    public function testTheCommandUsesTheLifetimeSetInTheAdmin(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->placedDaysAgo($order, 30);

        // Longer than the order's age: kept
        service('settings')->set('Orders.unpaidOrderLifetime', 40);
        $this->assertSame(40, OrdersConfig::current()->unpaidOrderLifetime);
        command('orders:release-unpaid');
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);

        // Turned off in the admin: kept, whatever the config default
        service('settings')->set('Orders.unpaidOrderLifetime', null);
        $this->assertFalse((new UnpaidOrders())->isEnabled());
        command('orders:release-unpaid');
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);

        // Shorter: cancelled
        service('settings')->set('Orders.unpaidOrderLifetime', 20);
        command('orders:release-unpaid');
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'cancelled']);
    }

    private function service(?int $lifetime): UnpaidOrders
    {
        $config                      = new OrdersConfig();
        $config->unpaidOrderLifetime = $lifetime;

        return new UnpaidOrders($config);
    }

    private function placedDaysAgo(Order $order, int $days): void
    {
        db_connect()->table('orders')->where('id', $order->id)
            ->update(['placed_at' => Time::now()->subDays($days)->toDateTimeString()]);
    }
}
