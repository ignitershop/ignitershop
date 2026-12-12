<?php

declare(strict_types=1);

namespace Tests\Unit\Orders;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\ViewModels\OrderActions;

/**
 * @internal
 */
final class OrderActionsTest extends CIUnitTestCase
{
    public function testAPendingOrderOffersTheNextStepAsPrimary(): void
    {
        $actions = OrderActions::for($this->order('pending', 'pending'));

        $this->assertSame([Status::Processing], $actions->statuses);
        $this->assertSame([PaymentStatus::Paid, PaymentStatus::Failed], $actions->payments);
        $this->assertTrue($actions->canCancel);
        $this->assertTrue($actions->isPrimary(Status::Processing));
        $this->assertFalse($actions->isPrimary(PaymentStatus::Paid));
        $this->assertFalse($actions->isEmpty());
    }

    public function testAnUnpaidPrepaidOrderMakesPaymentPrimary(): void
    {
        $actions = OrderActions::for($this->order('pending', 'pending'), true);

        $this->assertSame([Status::Processing], $actions->statuses);
        $this->assertTrue($actions->isPrimary(PaymentStatus::Paid));
        $this->assertFalse($actions->isPrimary(Status::Processing));
    }

    public function testAFailedPaymentOfAPrepaidOrderStillMakesPaymentPrimary(): void
    {
        $actions = OrderActions::for($this->order('pending', 'failed'), true);

        $this->assertTrue($actions->isPrimary(PaymentStatus::Paid));
    }

    public function testAPaidPrepaidOrderOffersTheNextStepAsPrimary(): void
    {
        $actions = OrderActions::for($this->order('pending', 'paid'), true);

        $this->assertTrue($actions->isPrimary(Status::Processing));
    }

    public function testACancelledPrepaidOrderHasNoPrimaryAction(): void
    {
        $this->assertNull(OrderActions::for($this->order('cancelled', 'pending'), true)->primary);
    }

    public function testAFinishedUnpaidOrderMakesPaymentPrimary(): void
    {
        $actions = OrderActions::for($this->order('completed', 'pending'));

        $this->assertSame([], $actions->statuses);
        $this->assertFalse($actions->canCancel);
        $this->assertTrue($actions->isPrimary(PaymentStatus::Paid));
    }

    public function testACancelledOrderHasNoPrimaryAction(): void
    {
        $actions = OrderActions::for($this->order('cancelled', 'pending'));

        $this->assertNull($actions->primary);
        $this->assertSame([PaymentStatus::Paid, PaymentStatus::Failed], $actions->payments);
    }

    public function testACancelledRefundedOrderHasNothingLeft(): void
    {
        $actions = OrderActions::for($this->order('cancelled', 'refunded'));

        $this->assertTrue($actions->isEmpty());
        $this->assertNull($actions->primary);
    }

    private function order(string $status, string $paymentStatus): Order
    {
        return new Order(['status' => $status, 'payment_status' => $paymentStatus]);
    }
}
