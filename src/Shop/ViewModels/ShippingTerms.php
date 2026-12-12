<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Core\Libraries\OfferedCountries;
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
        // Orders › Settings, stored by codeigniter4/settings (the config default behind it): empty or 0 is off
        $days = setting('Orders.shipWithinWorkingDays');
        $days = is_numeric($days) && (int) $days > 0 ? (int) $days : null;

        return new self((new ShippingService())->fixedRates($homeCountry, OfferedCountries::current($homeCountry)), $days);
    }
}
