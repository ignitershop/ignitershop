<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use IgniterShop\Catalog\Entities\ProductImage;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Catalog\Models\ProductImageModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\OrderItem;

/**
 * Small pictures for the item rows of order e-mails and the order page: the
 * variant's first image, else the product's first general one (never
 * another variant's), as a URL of a JPEG rendition. The e-mails get none
 * while Orders::$mailItemImages is off, the page always has them; an item
 * without such a picture has none.
 *
 * @internal
 */
final class OrderItemImages
{
    /**
     * @param list<OrderItem> $items
     *
     * @return array<int, string> image URL by order item id
     */
    public function forItems(array $items): array
    {
        $config = config(OrdersConfig::class);

        return $config->mailItemImages ? $this->resolve($items, $config->mailItemImageWidth) : [];
    }

    /**
     * The pictures of the order page, whatever the e-mail setting.
     *
     * @param list<OrderItem> $items
     * @param int             $width displayed width in pixels
     *
     * @return array<int, string> image URL by order item id
     */
    public function forPage(array $items, int $width): array
    {
        return $this->resolve($items, $width);
    }

    /**
     * @param list<OrderItem> $items
     *
     * @return array<int, string>
     */
    private function resolve(array $items, int $width): array
    {
        $variantIds = array_values(array_unique(array_filter(array_map(static fn (OrderItem $item): ?int => $item->variant_id, $items))));

        if ($variantIds === []) {
            return [];
        }

        $productOf = [];

        foreach (model(ProductVariantModel::class, false)->withDeleted()->select('id, product_id')->whereIn('id', $variantIds)->findAll() as $variant) {
            $productOf[(int) $variant->id] = (int) $variant->product_id;
        }

        $images = [];

        foreach (model(ProductImageModel::class, false)->ofProducts(array_values(array_unique($productOf))) as $image) {
            $images[$image->product_id][] = $image;
        }

        $urls = [];

        foreach ($items as $item) {
            $productId = $item->variant_id === null ? null : ($productOf[$item->variant_id] ?? null);
            $url       = $productId === null ? null : $this->url($images[$productId] ?? [], $item->variant_id, $width);

            if ($url !== null) {
                $urls[$item->id] = $url;
            }
        }

        return $urls;
    }

    /**
     * @param list<ProductImage> $images
     */
    private function url(array $images, ?int $variantId, int $width): ?string
    {
        $own     = array_values(array_filter($images, static fn (ProductImage $image): bool => $variantId !== null && $image->variant_id === $variantId));
        $general = array_values(array_filter($images, static fn (ProductImage $image): bool => $image->variant_id === null));
        $image   = $own[0] ?? $general[0] ?? null;

        if (! $image instanceof ProductImage) {
            return null;
        }

        $renditions = new ImageRenditions();
        $widths     = $renditions->widths($image->width);

        if ($widths === []) {
            return null;
        }

        // The smallest rendition twice as wide as shown, for sharp screens; else the largest there is
        $wanted = array_values(array_filter($widths, static fn (int $candidate): bool => $candidate >= $width * 2));

        return $renditions->url($image->path, $wanted[0] ?? end($widths), ImageRenditions::JPEG);
    }
}
