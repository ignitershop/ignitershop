<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Data\PaymentInstruction;
use IgniterShop\Payments\Drivers\CashOnDelivery;
use IgniterShop\Payments\Entities\PaymentMethod;

/**
 * @internal
 */
final class CashOnDeliveryTest extends CIUnitTestCase
{
    public function testFeeComesFromTheMethod(): void
    {
        $driver = new CashOnDelivery();

        $this->assertSame(150, $driver->feeGross($this->method(150)));
        $this->assertSame(0, $driver->feeGross($this->method(0)));
    }

    public function testStartReturnsOfflineInstructionWithAmount(): void
    {
        $context     = new PaymentContext('01JD0000000000000000000000', '2026000001', 6140, 'customer@example.com');
        $instruction = (new CashOnDelivery())->start($this->method(150), $context);

        $this->assertSame(PaymentInstruction::TYPE_OFFLINE, $instruction->type);
        $this->assertSame('Payments.cashOnDelivery.instructions', $instruction->messageKey);
        $this->assertSame(['amount_gross' => 6140], $instruction->details);
    }

    public function testIsOfflineWithoutRefunds(): void
    {
        $driver = new CashOnDelivery();

        $this->assertFalse($driver->isOnline());
        $this->assertFalse($driver->supportsRefund());
        $this->assertFalse($driver->requiresPrepayment());
    }

    private function method(int $fee): PaymentMethod
    {
        return new PaymentMethod(['code' => 'cash_on_delivery', 'driver' => CashOnDelivery::class, 'fee_gross' => $fee]);
    }
}
