<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Shipping\Data\FixedRate;
use IgniterShop\Shipping\Services\ShippingService;

/**
 * What the shop can truthfully say about shipping to search engines,
 * the same for every product: the flat prices per country and the
 * dispatch time of goods in stock. See ShippingDetailsJsonLd.
 *
 * @internal
 */
final readonly class ShippingTerms
{
    /**
     * @param list<FixedRate> $rates        ShippingService::fixedRates()
     * @param int|null        $dispatchDays working days within which goods in stock are dispatched, null when not stated
     */
    public function __construct(public array $rates = [], public ?int $dispatchDays = null)
    {
    }

    /**
     * @param string $homeCountry the seller's ISO country (SellerSettings::homeCountry())
     */
    public static function current(string $homeCountry): self
    {
        $days = OrdersConfig::current()->shipWithinWorkingDays;

        return new self((new ShippingService())->fixedRates($homeCountry), $days !== null && $days > 0 ? $days : null);
    }
}
