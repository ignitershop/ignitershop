<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Enums\IssueTrigger;
use IgniterShop\Invoices\Libraries\IssuancePolicy;
use IgniterShop\Orders\Entities\Order;

/**
 * @internal
 */
final class IssuancePolicyTest extends CIUnitTestCase
{
    public function testPrepaidBankTransferIsInvoicedWhenPaid(): void
    {
        $policy = $this->policy();

        $this->assertSame(IssueTrigger::Paid, $policy->triggerFor('bank_transfer'));
        $this->assertTrue($policy->shouldIssue($this->order('bank_transfer'), IssueTrigger::Paid));
        $this->assertFalse($policy->shouldIssue($this->order('bank_transfer'), IssueTrigger::Shipped));
    }

    public function testCashOnDeliveryIsInvoicedWhenShipped(): void
    {
        $policy = $this->policy();

        $this->assertSame(IssueTrigger::Shipped, $policy->triggerFor('cash_on_delivery'));
        $this->assertTrue($policy->shouldIssue($this->order('cash_on_delivery'), IssueTrigger::Shipped));
        $this->assertFalse($policy->shouldIssue($this->order('cash_on_delivery'), IssueTrigger::Paid));
    }

    public function testAnOnlineMethodIsAlwaysInvoicedWhenPaid(): void
    {
        $config                  = new InvoicesConfig();
        $config->issueOnShipment = ['gateway'];
        $policy                  = new IssuancePolicy($config, static fn (string $code): bool => $code === 'gateway');

        $this->assertSame(IssueTrigger::Paid, $policy->triggerFor('gateway'));
    }

    public function testTheShipmentListIsConfigurable(): void
    {
        $config                  = new InvoicesConfig();
        $config->issueOnShipment = ['invoice_on_delivery'];
        $policy                  = new IssuancePolicy($config, static fn (string $code): bool => false);

        $this->assertSame(IssueTrigger::Shipped, $policy->triggerFor('invoice_on_delivery'));
        $this->assertSame(IssueTrigger::Paid, $policy->triggerFor('cash_on_delivery'));
    }

    public function testACancelledOrderIsNeverInvoiced(): void
    {
        $order         = $this->order('cash_on_delivery');
        $order->status = 'cancelled';

        $this->assertFalse($this->policy()->shouldIssue($order, IssueTrigger::Shipped));
    }

    private function policy(): IssuancePolicy
    {
        return new IssuancePolicy(new InvoicesConfig(), static fn (string $code): bool => false);
    }

    private function order(string $paymentMethodCode): Order
    {
        return new Order(['status' => 'shipped', 'payment_status' => 'pending', 'payment_method_code' => $paymentMethodCode]);
    }
}
