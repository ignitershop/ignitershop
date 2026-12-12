<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Core\Libraries\ShopCurrency;
use IgniterShop\Shop\Enums\StockState;

/**
 * schema.org Product data for a product page, one Offer per variant.
 *
 * @internal
 */
final class ProductJsonLd
{
    /**
     * HEX_TAG writes < and > as \u003C and \u003E, so a text containing
     * </script> or <!-- cannot end the script element it is printed in.
     */
    public const int FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /**
     * @param list<array<string, mixed>> $reviews  schema.org Review objects, used only with a published rating
     * @param string                     $country  the seller's ISO country (SellerSettings::homeCountry()); without it no return policy is sent, as Google requires it
     * @param ShippingTerms|null         $shipping what the shop states about shipping; null sends no shippingDetails
     *
     * @return array<string, mixed>
     */
    public static function data(ProductView $product, string $url, string $brand, array $reviews = [], string $country = '', ?ShippingTerms $shipping = null): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type'    => 'Product',
            'name'     => $product->name,
            'url'      => $url,
            'brand'    => ['@type' => 'Brand', 'name' => $brand],
        ];

        $long        = service('richText')->toText($product->description);
        $description = trim($long !== '' ? $long : $product->shortDescription);

        if ($description !== '') {
            $data['description'] = $description;
        }

        // A product of one variant is that variant; with several, each
        // offer carries its own SKU.
        if (count($product->variants) === 1) {
            $data['sku'] = $product->variants[0]->sku;

            if ($product->variants[0]->gtin !== null && $product->variants[0]->gtin !== '') {
                $data['gtin'] = $product->variants[0]->gtin;
            }
        }

        $properties = array_values(array_filter($product->specs, static fn (array $spec): bool => $spec['name'] !== ''));

        if ($properties !== []) {
            $data['additionalProperty'] = array_map(static fn (array $spec): array => ['@type' => 'PropertyValue', 'name' => $spec['name'], 'value' => $spec['value']], $properties);
        }

        $offers = [];

        foreach ($product->variants as $variant) {
            $offers[] = [
                '@type'         => 'Offer',
                'sku'           => $variant->sku,
                'price'         => self::decimal($variant->price->priceGross),
                'priceCurrency' => ShopCurrency::code(),
                'availability'  => self::availability($variant->stock),
                'itemCondition' => 'https://schema.org/NewCondition',
                'url'           => $url,
            ];

            if ($variant->gtin !== null && $variant->gtin !== '') {
                $offers[array_key_last($offers)]['gtin'] = $variant->gtin;
            }

            if ($shipping instanceof ShippingTerms) {
                $details = ShippingDetailsJsonLd::for($shipping, $variant, $variant->price->priceGross, ShopCurrency::code());

                if ($details !== []) {
                    $offers[array_key_last($offers)]['shippingDetails'] = $details;
                }
            }

            // The shop's general policy (Organization) does not apply to goods made to order
            if ($product->isMadeToMeasure && $country !== '') {
                $offers[array_key_last($offers)]['hasMerchantReturnPolicy'] = [
                    '@type'                => 'MerchantReturnPolicy',
                    'applicableCountry'    => $country,
                    'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
                ];
            }
        }

        $images = array_map(static fn (ImageView $image): string => $image->largest, $product->images);

        if ($images !== []) {
            $data['image'] = $images;
        }

        if ($offers !== []) {
            $data['offers'] = $offers;
        }

        // Only published ratings, and the reviews only next to them
        if ($product->rating instanceof ProductRating && $product->rating->hasRatings()) {
            $data['aggregateRating'] = [
                '@type'       => 'AggregateRating',
                'ratingValue' => $product->rating->average(),
                'reviewCount' => $product->rating->count,
                'bestRating'  => ProductRating::MAX,
                'worstRating' => 1,
            ];

            if ($reviews !== []) {
                $data['review'] = $reviews;
            }
        }

        return $data;
    }

    /**
     * @param list<array<string, mixed>> $reviews  see data()
     * @param ShippingTerms|null         $shipping see data()
     */
    public static function encode(ProductView $product, string $url, string $brand, array $reviews = [], string $country = '', ?ShippingTerms $shipping = null): string
    {
        return json_encode(self::data($product, $url, $brand, $reviews, $country, $shipping), self::FLAGS);
    }

    /**
     * Cents as a decimal string ("24.90"); money never goes through a float.
     */
    public static function decimal(int $cents): string
    {
        $sign  = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($cents, 100), $cents % 100);
    }

    public static function availability(StockState $stock): string
    {
        return match ($stock) {
            StockState::InStock     => 'https://schema.org/InStock',
            StockState::Backorder   => 'https://schema.org/BackOrder',
            StockState::MadeToOrder => 'https://schema.org/MadeToOrder',
            StockState::OutOfStock  => 'https://schema.org/OutOfStock',
        };
    }
}
