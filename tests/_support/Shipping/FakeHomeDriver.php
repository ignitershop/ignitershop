<?php

declare(strict_types=1);

namespace Tests\Support\Shipping;

use IgniterShop\Shipping\Drivers\FlatRate;
use Override;

/**
 * The fake carrier's delivery to an address.
 */
final class FakeHomeDriver extends FlatRate
{
    public const string CODE = 'fake_home';

    #[Override]
    public function carrier(): string
    {
        return FakeCarrier::CODE;
    }
}
