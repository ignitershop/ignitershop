<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Drivers\ManualCarrier;
use IgniterShop\Shipping\Drivers\Pickup;

class Shipping extends BaseConfig
{
    /**
     * Shipping drivers by code => class of a ShippingDriverInterface. The
     * code is what `shipping_methods.driver` stores, so a class can move
     * without touching the data. Only drivers listed here can be chosen in
     * the admin or used at checkout, and each class is checked before it
     * is built. A domain or an installation adds its own
     * from a Config/Registrar.php (string keys are merged):
     *
     *     public static function Shipping(): array
     *     {
     *         return ['drivers' => [MyCourier::CODE => MyCourier::class]];
     *     }
     *
     * @var array<string, string>
     */
    public array $drivers = [
        FlatRate::CODE => FlatRate::class,
        Pickup::CODE   => Pickup::class,
    ];

    /**
     * Carriers by code (CarrierInterface::code()) => class. A carrier
     * domain adds its own from its Registrar (`carriers` key; string keys
     * are merged). Shipping drivers name their carrier by this code.
     * CarrierRegistry builds only CarrierInterface classes whose code()
     * equals their key; anything else is logged and left out.
     *
     * @var array<string, string>
     */
    public array $carriers = [
        ManualCarrier::CODE => ManualCarrier::class,
    ];

    /**
     * shipments:sync polls shipments created within this many days that
     * have not reached a final status.
     */
    public int $syncDays = 60;
}
