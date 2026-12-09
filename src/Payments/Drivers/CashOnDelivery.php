<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Drivers;

use IgniterShop\Payments\Contracts\PaymentDriverInterface;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Data\PaymentInstruction;
use IgniterShop\Payments\Entities\PaymentMethod;

/**
 * Cash on delivery (dobierka). The customer pays the courier; the method's
 * `fee_gross` is added to the order.
 */
class CashOnDelivery implements PaymentDriverInterface
{
    /**
     * Stored in the `driver` column; never change it.
     */
    public const string CODE = 'cash_on_delivery';

    public function label(): string
    {
        return lang('Payments.drivers.cashOnDelivery');
    }

    public function start(PaymentMethod $method, PaymentContext $context): PaymentInstruction
    {
        return PaymentInstruction::offline('Payments.cashOnDelivery.instructions', [
            'amount_gross' => $context->amountGross,
        ]);
    }

    public function feeGross(PaymentMethod $method): int
    {
        return $method->feeGross();
    }

    public function isOnline(): bool
    {
        return false;
    }

    public function requiresPrepayment(): bool
    {
        return false;
    }

    public function supportsRefund(): bool
    {
        return false;
    }
}
