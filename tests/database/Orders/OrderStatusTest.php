<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\Events\Events;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;

/**
 * @internal
 */
final class OrderStatusTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;

    private OrderStatus $status;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->status = new OrderStatus();
    }

    public function testFollowsTheHappyPathAndWritesHistory(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $user  = $this->makeUser();

        $order = $this->status->change($order, Status::Processing, (int) $user->id, 'Packing');
        $order = $this->status->change($order, Status::Shipped);
        $order = $this->status->change($order, Status::Completed);

        $this->assertSame('completed', $order->status);
        $this->seeNumRecords(4, 'order_status_history', ['order_id' => $order->id, 'field' => 'status']);
        $this->seeInDatabase('order_status_history', ['order_id' => $order->id, 'from_status' => 'pending', 'to_status' => 'processing', 'note' => 'Packing', 'user_id' => $user->id]);
        $this->seeInDatabase('order_status_history', ['order_id' => $order->id, 'from_status' => 'shipped', 'to_status' => 'completed', 'user_id' => null]);
    }

    public function testRefusesTransitionsOutsideTheFlow(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        $this->assertRefused($order, Status::Shipped);
        $this->assertRefused($order, Status::Pending);

        $order = $this->status->change($order, Status::Processing);
        $order = $this->status->change($order, Status::Shipped);
        $order = $this->status->change($order, Status::Completed);

        $this->assertRefused($order, Status::Cancelled);
        $this->seeNumRecords(4, 'order_status_history', ['order_id' => $order->id]);
    }

    public function testUsesTheStoredStatusNotAStaleCopy(): void
    {
        $stale = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->status->cancel($stale);

        $this->assertRefused($stale, Status::Processing);
    }

    public function testCancellingPutsTheStockBackOnce(): void
    {
        $tracked   = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $untracked = $this->makeVariant('U-1', 1000, ['track_stock' => 0, 'stock_on_hand' => 5]);
        $order     = $this->placeOrder([$tracked => 2, $untracked => 1]);
        $this->seeInDatabase('product_variants', ['id' => $tracked, 'stock_on_hand' => 3]);

        $order = $this->status->change($order, Status::Processing);
        $order = $this->status->cancel($order, null, 'Customer asked');

        $this->assertTrue($order->isCancelled());
        $this->seeInDatabase('product_variants', ['id' => $tracked, 'stock_on_hand' => 5]);
        $this->seeInDatabase('product_variants', ['id' => $untracked, 'stock_on_hand' => 5]);
        $this->seeInDatabase('order_items', ['order_id' => $order->id, 'variant_id' => $tracked, 'stock_deducted' => 0]);

        $this->assertRefused($order, Status::Cancelled);
        $this->seeInDatabase('product_variants', ['id' => $tracked, 'stock_on_hand' => 5]);
    }

    public function testCancellingRecordsTheReturnedStock(): void
    {
        $variantId = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $order     = $this->placeOrder([$variantId => 2]);
        $user      = $this->makeUser();

        $this->status->cancel($order, (int) $user->id);

        $this->seeInDatabase('stock_movements', [
            'variant_id'      => $variantId,
            'change'          => 2,
            'stock_after'     => 5,
            'reason'          => 'order_cancelled',
            'reference_type'  => 'order',
            'reference_id'    => $order->id,
            'reference_label' => $order->number,
            'user_id'         => $user->id,
        ]);
        $this->seeNumRecords(1, 'stock_movements', ['variant_id' => $variantId, 'reason' => 'order_cancelled']);
    }

    public function testCancellingAnOrderOfADeletedVariant(): void
    {
        $variantId = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $order     = $this->placeOrder([$variantId => 1]);
        db_connect()->table('product_variants')->where('id', $variantId)->delete();

        $order = $this->status->cancel($order);

        $this->assertSame('cancelled', $order->status);
    }

    public function testFiresStatusChangedAndQueuesMailsForShippedAndCancelled(): void
    {
        $order    = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $changes  = [];
        $listener = static function (Order $order, ?Status $from = null, ?Status $to = null) use (&$changes): void {
            $changes[] = $from?->value . '>' . $to?->value;
        };
        Events::on('order.statusChanged', $listener);

        try {
            $order = $this->status->change($order, Status::Processing);
            $order = $this->status->change($order, Status::Shipped);
            $this->status->cancel($order);
        } finally {
            Events::removeListener('order.statusChanged', $listener);
        }

        $this->assertSame(['pending>processing', 'processing>shipped', 'shipped>cancelled'], $changes);

        $mails = array_map(
            static fn (array $row): string => json_decode((string) $row['payload'], true)['data']['mail'] ?? '',
            db_connect()->table('queue_jobs')->where('queue', 'emails')->orderBy('id')->get()->getResultArray(),
        );
        $this->assertSame(['confirmation', 'shipped', 'cancelled'], $mails);
    }

    public function testMarkingPaidUpdatesThePaymentAndHistory(): void
    {
        $order    = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $fired    = [];
        $listener = static function (Order $order, ?PaymentStatus $from = null, ?PaymentStatus $to = null) use (&$fired): void {
            $fired[] = (string) $to?->value;
        };
        Events::on('order.paymentStatusChanged', $listener);

        try {
            $order = $this->status->markPaid($order, null, 'Bank statement 12');
        } finally {
            Events::removeListener('order.paymentStatusChanged', $listener);
        }

        $this->assertTrue($order->isPaid());
        $this->assertSame('pending', $order->status);
        $this->assertSame(['paid'], $fired);
        $this->seeInDatabase('payments', ['order_id' => $order->id, 'type' => 'payment', 'status' => 'paid']);
        $this->seeInDatabase('order_status_history', ['order_id' => $order->id, 'field' => 'payment_status', 'from_status' => 'pending', 'to_status' => 'paid', 'note' => 'Bank statement 12']);

        try {
            $this->status->markPaid($order);
            $this->fail('An order was marked paid twice.');
        } catch (OrderException $e) {
            $this->assertArrayHasKey('payment_status', $e->getErrors());
        }

        $order = $this->status->changePayment($order, PaymentStatus::Refunded);
        $this->seeInDatabase('payments', ['order_id' => $order->id, 'status' => 'refunded']);
    }

    public function testNextStatuses(): void
    {
        $this->assertSame([PaymentStatus::Paid, PaymentStatus::Failed], OrderStatus::nextPaymentStatuses(PaymentStatus::Pending));
        $this->assertSame([], OrderStatus::nextPaymentStatuses(PaymentStatus::Refunded));
    }

    private function assertRefused(Order $order, Status $to): void
    {
        try {
            $this->status->change($order, $to);
            $this->fail('The order went to ' . $to->value . '.');
        } catch (OrderException $e) {
            $this->assertArrayHasKey('status', $e->getErrors());
        }
    }
}
