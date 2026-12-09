<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Shop\Enums\StockState;
use IgniterShop\Shop\ViewModels\ProductCard;

/**
 * Builds the product cards of listings, a fixed number of queries for
 * any number of products: texts, variants, main images, net prices,
 * ratings and the "New" sticker.
 *
 * @internal
 */
final readonly class ProductCardFactory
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
        ?BaseConnection $db = null,
    ) {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Cards for products in the given order. Each is priced by its cheapest
     * variant; a product without a text or a live variant is left out.
     *
     * @param list<int> $productIds
     *
     * @return list<ProductCard>
     */
    public function cards(array $productIds, string $locale): array
    {
        if ($productIds === []) {
            return [];
        }

        $texts    = $this->texts->translations('product_translations', 'product_id', $productIds, $locale);
        $variants = $this->variants->ofProducts($productIds);
        $images   = $this->images->ofProducts($productIds, array_map(static fn (array $text): string => (string) $text['name'], $texts), true);
        $netRates = $this->prices->netRates($productIds);
        $ratings  = $this->ratings->ratings($productIds);
        $newSince = self::newSince();
        $created  = $newSince === null ? [] : array_column($this->db->table('products')->select('id, created_at')->whereIn('id', $productIds)->get()->getResultArray(), 'created_at', 'id');
        $cards    = [];
        $cheapest = [];

        // The cheapest variant prices the card, the first one on a tie
        foreach ($productIds as $productId) {
            if (! isset($texts[$productId], $variants[$productId])) {
                continue;
            }

            foreach ($variants[$productId] as $variant) {
                if (! isset($cheapest[$productId]) || $variant->price_gross < $cheapest[$productId]->price_gross) {
                    $cheapest[$productId] = $variant;
                }
            }
        }

        $lowestPrices = $this->prices->lowestPrices(array_values($cheapest));

        foreach ($productIds as $productId) {
            if (! isset($cheapest[$productId])) {
                continue;
            }

            $priced      = $cheapest[$productId];
            $prices      = [];
            $madeToOrder = true;
            $leadTimes   = [];

            foreach ($variants[$productId] as $variant) {
                $prices[$variant->price_gross] = true;
                $madeToOrder                   = $madeToOrder && $variant->isMadeToOrder();

                if ($variant->lead_time_days !== null) {
                    $leadTimes[] = $variant->lead_time_days;
                }
            }

            $badge = trim((string) ($texts[$productId]['badge'] ?? ''));

            $cards[] = new ProductCard(
                $productId,
                (string) $texts[$productId]['name'],
                (string) $texts[$productId]['slug'],
                (string) ($texts[$productId]['short_description'] ?? ''),
                $this->prices->tagWithNet($priced, $netRates[$productId] ?? null, $lowestPrices),
                count($prices) > 1,
                $images[$productId][0] ?? null,
                madeToOrder: $madeToOrder,
                leadTimeDays: $madeToOrder && $leadTimes !== [] ? max($leadTimes) : null,
                rating: $ratings[$productId] ?? null,
                quickVariantId: count($variants[$productId]) === 1 && StockState::of($priced)->isPurchasable() && ! $priced->requiresPersonalization() ? (int) $priced->id : null,
                badge: $badge === '' ? null : $badge,
                isNew: $newSince !== null && isset($created[$productId]) && (string) $created[$productId] >= $newSince,
            );
        }

        return $cards;
    }

    /**
     * Cards for products in the given order; ids that are not visible any
     * more (not active, deleted) are left out.
     *
     * @param list<int> $productIds
     *
     * @return list<ProductCard>
     */
    public function visibleCards(array $productIds, string $locale): array
    {
        if ($productIds === []) {
            return [];
        }

        $visible = array_map(intval(...), array_column(
            $this->db->table('products')
                ->select('id')
                ->whereIn('id', $productIds)
                ->where('status', ProductStatus::Active->value)
                ->where('deleted_at')
                ->get()
                ->getResultArray(),
            'id',
        ));

        return $this->cards(array_values(array_filter($productIds, static fn (int $id): bool => in_array($id, $visible, true))), $locale);
    }

    /**
     * Products created at or after this time get the "New" sticker; null
     * when Shop::$newBadgeDays is 0.
     */
    private static function newSince(): ?string
    {
        $days = config(Shop::class)->newBadgeDays;

        return $days > 0 ? date('Y-m-d H:i:s', time() - $days * 86400) : null;
    }
}
