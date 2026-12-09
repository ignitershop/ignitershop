<?php

declare(strict_types=1);

namespace Tests\Support\Settings;

/**
 * Switches the seller between VAT payer and non-payer through the real
 * setting (Seller.vatId). Call forgetVatMode() in tearDown(): the settings
 * service keeps the value in memory after the test's rollback.
 */
trait VatModeFixtures
{
    protected function sellerIsVatPayer(bool $vatPayer = true): void
    {
        if ($vatPayer) {
            service('settings')->set('Seller.vatId', 'SK2020123456');
        } else {
            service('settings')->forget('Seller.vatId');
        }
    }

    protected function forgetVatMode(): void
    {
        service('settings')->forget('Seller.vatId');
    }
}
