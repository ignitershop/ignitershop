<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Entities\PaymentMethod;

/**
 * @internal
 */
final class PaymentOptionTest extends CIUnitTestCase
{
    public function testWithoutARuleEveryShippingIsAllowed(): void
    {
        $option = new PaymentOption('bank_transfer', 'Bank transfer', null, 0, false);

        $this->assertTrue($option->allowsShipping('courier'));
        $this->assertTrue($option->allowsShipping('pickup'));
        $this->assertTrue($option->allowsShipping(null));
    }

    public function testOnlyTheListedShippingIsAllowed(): void
    {
        $option = new PaymentOption('cash_on_delivery', 'Cash on delivery', null, 150, false, ['courier']);

        $this->assertTrue($option->allowsShipping('courier'));
        $this->assertFalse($option->allowsShipping('pickup'));
        // No shipping chosen yet: nothing rules it out.
        $this->assertTrue($option->allowsShipping(null));
    }

    public function testTheEntityReadsTheJsonColumn(): void
    {
        $method = new PaymentMethod();
        $method->injectRawData(['code' => 'cash_on_delivery', 'allowed_shipping_codes' => '["courier","parcel_locker"]']);
        $this->assertSame(['courier', 'parcel_locker'], $method->allowedShippingCodes());

        $method->injectRawData(['code' => 'bank_transfer', 'allowed_shipping_codes' => null]);
        $this->assertNull($method->allowedShippingCodes());
    }
}
