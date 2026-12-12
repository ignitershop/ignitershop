<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Catalog\Libraries\ProductDocuments;
use IgniterShop\Media\Entities\Media;
use IgniterShop\Media\Libraries\MediaTypes;
use IgniterShop\Media\Services\MediaService;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Shop\Config\Shop as ShopConfig;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\Breadcrumbs;
use IgniterShop\Shop\ViewModels\Manufacturer;
use IgniterShop\Shop\ViewModels\PageMeta;
use IgniterShop\Shop\ViewModels\ProductJsonLd;
use IgniterShop\Shop\ViewModels\ProductRating;
use IgniterShop\Shop\ViewModels\ProductView;
use IgniterShop\Shop\ViewModels\ShippingTerms;

/**
 * Everything the product page shows around the product itself: SEO meta
 * with the JSON-LD, breadcrumbs, the manufacturer (GPSR), public
 * documents and the shop-wide notes.
 *
 * @internal
 */
final readonly class ProductPageBuilder
{
    public function __construct(private StorefrontCatalog $catalog, private LocaleUrls $localeUrls)
    {
    }

    /**
     * The data of the product view (IgniterShop\Shop\Views\Shop\product).
     *
     * @return array<string, mixed>
     */
    public function data(ProductView $product, string $locale): array
    {
        $url         = url_to('shop-product', $product->slug);
        $primary     = $this->catalog->primaryCategoryId($product->id);
        $breadcrumbs = Breadcrumbs::to(
            lang('Shop.breadcrumbs.home'),
            url_to('home'),
            $primary === null ? [] : $this->catalog->categoryTrail($primary, $locale),
            ['name' => $product->name, 'url' => $url],
        );

        helper('media');

        $country = SellerSettings::homeCountry();

        return [
            'meta' => new PageMeta(
                $product->metaTitle,
                $product->metaDescription,
                $url,
                $this->localeUrls->alternates('shop-product', array_map(static fn (string $slug): array => [$slug], $this->catalog->productSlugs($product->id))),
                'product',
                [ProductJsonLd::encode($product, $url, (string) setting('Shop.name'), self::jsonLdReviews($product), $country, ShippingTerms::current($country)), $breadcrumbs->jsonLd()],
                $product->mainImage(),
                $product->name,
            ),
            'product' => $product,
            // Quantity prices for the live "at N pcs" line
            'tierData'    => $product->tierData(),
            'breadcrumbs' => $breadcrumbs,
            // The header marks the sections above it
            'menuCategoryId' => $primary,
            'manufacturer'   => Manufacturer::fromSeller((new SellerSettings())->all(), $locale),
            // The Cart domain owns the cart-add route; until it is
            // installed the form is shown disabled.
            'cartEnabled' => route_to('cart-add') !== false,
            // "incl. VAT" only when the seller charges VAT.
            // Prices without VAT (a section for businesses) say so themselves
            'vatPayer' => (new VatMode())->isVatPayer() && ! ($product->variants !== [] && $product->variants[0]->price->showsNet()),
            // Public documents (manuals, data sheets), previewed in the viewer
            'documents' => self::documents($product->id),
            // Settings › Shop: shipping and returns, the same for every product
            'deliveryNote' => trim((string) setting('Shop.deliveryNote')),
        ];
    }

    /**
     * Published reviews for the JSON-LD, only asked for when the product
     * has a rating.
     *
     * @return list<array<string, mixed>>
     */
    private static function jsonLdReviews(ProductView $product): array
    {
        if (! $product->rating instanceof ProductRating || ! $product->rating->hasRatings()) {
            return [];
        }

        return (new ProductRatings())->jsonLdReviews($product->id, config(ShopConfig::class)->jsonLdReviews);
    }

    /**
     * The product's public documents as the page lists them.
     *
     * @return list<array{label: string, name: string, kind: string, mime: string, type: string, size: string, url: string, downloadUrl: string}>
     */
    private static function documents(int $productId): array
    {
        return array_map(static fn (Media $media): array => [
            'label'       => $media->label(),
            'name'        => $media->original_name,
            'kind'        => $media->kind(),
            'mime'        => $media->mime,
            'type'        => strtoupper($media->extension()),
            'size'        => MediaTypes::formatSize($media->size),
            'url'         => $media->publicUrl(),
            'downloadUrl' => $media->publicUrl(true),
        ], (new MediaService())->listOf(ProductDocuments::SOURCE, $productId, true));
    }
}
