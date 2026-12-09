<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use Closure;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Enums\IssueTrigger;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Payments\Services\PaymentService;

/**
 * When an order gets its invoice:
 *
 *  - an online payment method (gateway): once paid;
 *  - an offline method listed in Invoices::$issueOnShipment (cash on
 *    delivery): once shipped, because the customer pays the courier;
 *  - any other offline method (bank transfer, paid in advance): once paid.
 *
 * @internal
 */
final readonly class IssuancePolicy
{
    private InvoicesConfig $config;

    /**
     * @var Closure(string): bool
     */
    private Closure $isOnline;

    /**
     * @param (Closure(string): bool)|null $isOnline whether the payment method (by code) is an online gateway
     */
    public function __construct(?InvoicesConfig $config = null, ?Closure $isOnline = null)
    {
        $this->config = $config ?? config(InvoicesConfig::class);
        // A method no longer active is unknown here; it counts as offline.
        $this->isOnline = $isOnline ?? static fn (string $code): bool => (new PaymentService())->find($code)?->isOnline === true;
    }

    /**
     * The event that issues the invoice of an order paid with the method.
     */
    public function triggerFor(string $paymentMethodCode): IssueTrigger
    {
        if (($this->isOnline)($paymentMethodCode)) {
            return IssueTrigger::Paid;
        }

        return in_array($paymentMethodCode, $this->config->issueOnShipment, true)
            ? IssueTrigger::Shipped
            : IssueTrigger::Paid;
    }

    public function shouldIssue(Order $order, IssueTrigger $event): bool
    {
        return ! $order->isCancelled() && $this->triggerFor($order->payment_method_code) === $event;
    }
}
