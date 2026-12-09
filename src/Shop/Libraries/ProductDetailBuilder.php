<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Contracts\MetaSuggesterInterface;
use IgniterShop\Catalog\Data\MetaSubject;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Libraries\Specs;
use IgniterShop\Catalog\Services\PriceTiers;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Shop\Enums\StockState;
use IgniterShop\Shop\ViewModels\PriceTag;
use IgniterShop\Shop\ViewModels\ProductView;
use IgniterShop\Shop\ViewModels\VariantView;

/**
 * Builds the view of one product for its page: texts with the SEO
 * fallbacks, every variant with its options, price, stock and quantity
 * prices, the gallery and the rating.
 *
 * @internal
 */
final readonly class ProductDetailBuilder
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(
        private CatalogTexts $texts,
        private StorefrontVariants $variants,
        private StorefrontImages $images,
        private StorefrontPrices $prices,
        private ProductRatings $ratings,
        private MetaSuggesterInterface $suggester,
        ?BaseConnection $db = null,
    ) {
        $this->db = $db ?? Database::connect();
    }

    /**
     * The product's view; null without any text. Whether a customer may see
     * the product is the caller's concern (StorefrontCatalog::productBySlug()).
     */
    public function build(int $productId, string $locale): ?ProductView
    {
        $text = $this->texts->translations('product_translations', 'product_id', [$productId], $locale)[$productId] ?? null;

        if ($text === null) {
            return null;
        }

        $name             = (string) $text['name'];
        $shortDescription = (string) ($text['short_description'] ?? '');
        $description      = (string) ($text['description'] ?? '');
        $metaTitle        = (string) ($text['meta_title'] ?? '');
        $metaDescription  = (string) ($text['meta_description'] ?? '');
        $variants         = $this->variantViews($productId, $locale);
        $suggestion       = $this->suggester->suggest(new MetaSubject(MetaSubject::PRODUCT, $name, self::firstNonBlank($shortDescription, $description), $locale));

        return new ProductView(
            $productId,
            $name,
            (string) $text['slug'],
            $shortDescription,
            $description,
            $metaTitle !== '' ? $metaTitle : $suggestion->title,
            $metaDescription !== '' ? $metaDescription : $suggestion->description,
            $variants,
            $this->images->ofProducts([$productId], [$productId => $name])[$productId] ?? [],
            $this->texts->productTextWithFallback($productId, $text, 'safety_info'),
            $this->texts->productTextWithFallback($productId, $text, 'care_instructions'),
            (new ProductService())->isMadeToMeasure($productId),
            Specs::parse((string) ($text['specs'] ?? '')),
            $this->ratings->ratings([$productId])[$productId] ?? null,
            service('productExtensions')->storefrontValues($productId),
        );
    }

    /**
     * @return list<VariantView>
     */
    private function variantViews(int $productId, string $locale): array
    {
        $variants   = $this->variants->ofProducts([$productId])[$productId] ?? [];
        $variantIds = array_map(static fn (ProductVariant $variant): int => $variant->id, $variants);
        $options    = $this->variants->optionsOf($variantIds, $locale);
        $netRate    = $this->prices->netRates([$productId])[$productId] ?? null;
        $tiers      = (new PriceTiers($this->db))->forVariants($variantIds);
        $lowest     = $this->prices->lowestPrices($variants);
        $tag        = static fn (int $gross): PriceTag => $netRate === null ? new PriceTag($gross) : (new PriceTag($gross))->withNet($netRate);
        $views      = [];

        foreach ($variants as $variant) {
            $views[] = new VariantView(
                $variant->id,
                $variant->sku,
                isset($options[$variant->id]) ? implode(', ', array_map(static fn (array $option): string => lang('Shop.product.optionValue', [$option['option'], $option['value']]), $options[$variant->id])) : $variant->sku,
                $this->prices->tagWithNet($variant, $netRate, $lowest),
                StockState::of($variant),
                array_map(static fn (array $tier): array => ['min' => $tier['min'], 'price' => $tag($tier['price'])], $tiers[$variant->id] ?? []),
                $variant->gtin,
                $options[$variant->id] ?? [],
                $variant->lead_time_days,
                $variant->requiresPersonalization(),
            );
        }

        return $views;
    }

    private static function firstNonBlank(string ...$texts): string
    {
        foreach ($texts as $text) {
            if (trim($text) !== '') {
                return $text;
            }
        }

        return '';
    }
}
