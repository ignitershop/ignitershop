<?php

declare(strict_types=1);

namespace Tests\Unit\Orders;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Orders\Data\CheckoutData;

/**
 * @internal
 */
final class CheckoutDataTest extends CIUnitTestCase
{
    public function testNormalisesEmailAndAddresses(): void
    {
        $data = $this->data();

        $this->assertSame('jana@example.com', $data->email);
        $this->assertSame(['name' => 'Jana', 'company' => '', 'street' => 'Main Street 1', 'city' => 'Springfield', 'zip' => '12345', 'country_code' => 'SK', 'phone' => ''], $data->billingAddress);
        $this->assertNull($data->shippingAddress);
    }

    public function testBillingSnapshotCarriesCompanyDetailsAndPhone(): void
    {
        $data = $this->data(companyName: 'Demo Ltd', companyId: '12345678');

        $snapshot = $data->billingSnapshot();

        $this->assertSame('Demo Ltd', $snapshot['company']);
        $this->assertSame('12345678', $snapshot['company_id']);
        $this->assertSame('', $snapshot['vat_id']);
        $this->assertSame('+1 202 555 0100', $snapshot['phone']);
    }

    public function testCustomerDetails(): void
    {
        $this->assertSame(
            ['first_name' => 'Jana', 'last_name' => 'Nováková', 'phone' => '+1 202 555 0100', 'company_name' => null, 'company_id' => null, 'tax_id' => null, 'vat_id' => null, 'billing_country_code' => 'SK'],
            $this->data()->customerDetails(),
        );
    }

    private function data(?string $companyName = null, ?string $companyId = null): CheckoutData
    {
        return new CheckoutData(
            email: '  Jana@Example.COM ',
            phone: '+1 202 555 0100',
            firstName: 'Jana',
            lastName: 'Nováková',
            billingAddress: ['name' => ' Jana ', 'street' => 'Main Street 1', 'city' => 'Springfield', 'zip' => '12345', 'country_code' => 'sk', 'extra' => 'ignored'],
            shippingAddress: null,
            shippingMethodCode: 'pickup',
            paymentMethodCode: 'bank_transfer',
            termsVersion: '1',
            termsAccepted: true,
            companyName: $companyName,
            companyId: $companyId,
        );
    }
}
