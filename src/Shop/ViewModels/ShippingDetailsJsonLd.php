<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Shop\Enums\StockState;

/**
 * schema.org OfferShippingDetails of one offer. Only what is true for
 * every buyer of that offer is stated; whatever is not known is left
 * out, never guessed.
 *
 * - Per destination country the cheapest method wins; countries with the
 *   same price are grouped into one block (Google takes one rate per
 *   block).
 * - A price is free when a single piece of the offer already reaches the
 *   method's free-shipping threshold. A threshold needing more pieces is
 *   not expressed: Google has no markup for it.
 * - The handling time (dispatch within N working days, counted from the
 *   next working day, so 1 to N) is stated for goods in stock (the
 *   shop-wide setting) and for made-to-order goods (their lead time, else
 *   the shop-wide setting), as the order page counts it. Backorder, out of
 *   stock and personalised goods get none. No transit time is stored, so none is sent.
 *
 * @internal
 */
final class ShippingDetailsJsonLd
{
    /**
     * @param int $itemGross the offer's gross price in cents
     *
     * @return list<array<string, mixed>> empty when nothing can be stated
     */
    public static function for(ShippingTerms $terms, VariantView $variant, int $itemGross, string $currency): array
    {
        $cheapest = [];

        foreach ($terms->rates as $rate) {
            $price = $rate->forOrderValue($itemGross);

            if (! isset($cheapest[$rate->countryCode]) || $price < $cheapest[$rate->countryCode]) {
                $cheapest[$rate->countryCode] = $price;
            }
        }

        ksort($cheapest);

        $byPrice = [];

        foreach ($cheapest as $country => $price) {
            $byPrice[$price][] = (string) $country;
        }

        $delivery = self::deliveryTime($variant, $terms->dispatchDays);
        $details  = [];

        foreach ($byPrice as $price => $countries) {
            $block = [
                '@type'               => 'OfferShippingDetails',
                'shippingRate'        => ['@type' => 'MonetaryAmount', 'value' => ProductJsonLd::decimal($price), 'currency' => $currency],
                'shippingDestination' => array_map(static fn (string $country): array => ['@type' => 'DefinedRegion', 'addressCountry' => $country], $countries),
            ];

            if ($delivery !== null) {
                $block['deliveryTime'] = $delivery;
            }

            $details[] = $block;
        }

        return $details;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function deliveryTime(VariantView $variant, ?int $dispatchDays): ?array
    {
        // As the order page counts it: a made-to-order variant its own lead
        // time, else the shop-wide dispatch time
        $own  = $variant->stock === StockState::MadeToOrder ? ($variant->leadTimeDays ?? 0) : 0;
        $days = match (true) {
            $variant->personalized                                  => null,
            $variant->stock === StockState::InStock                 => $dispatchDays,
            $variant->stock === StockState::MadeToOrder && $own > 0 => $own,
            $variant->stock === StockState::MadeToOrder             => $dispatchDays,
            default                                                 => null,
        };

        if ($days === null) {
            return null;
        }

        // Counted from the next working day, so at least one
        return [
            '@type'        => 'ShippingDeliveryTime',
            'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => $days, 'unitCode' => 'DAY'],
        ];
    }
}
