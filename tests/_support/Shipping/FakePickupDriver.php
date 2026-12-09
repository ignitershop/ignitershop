<?php

declare(strict_types=1);

namespace Tests\Support\Shipping;

use IgniterShop\Shipping\Contracts\PickupPointDriverInterface;
use IgniterShop\Shipping\Drivers\FlatRate;
use Override;

/**
 * The fake carrier's pickup point method.
 */
final class FakePickupDriver extends FlatRate implements PickupPointDriverInterface
{
    public const string CODE = 'fake_pickup';

    #[Override]
    public function carrier(): string
    {
        return FakeCarrier::CODE;
    }

    #[Override]
    public function requiresAddress(): bool
    {
        return false;
    }
}
