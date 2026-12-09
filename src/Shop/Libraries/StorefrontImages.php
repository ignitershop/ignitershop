<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Catalog\Entities\ProductImage;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Catalog\Models\ProductImageModel;
use IgniterShop\Shop\ViewModels\ImageView;

/**
 * The <picture> data of stored image files (ImageProcessor) for the
 * storefront: product images with their badges, and category images.
 *
 * @internal
 */
final class StorefrontImages
{
    /**
     * Images per product in display order. An image without alt text is
     * described by the product name.
     *
     * @param list<int>          $productIds
     * @param array<int, string> $names      product id => name
     * @param bool               $firstOnly  only each product's main image (listings)
     *
     * @return array<int, list<ImageView>>
     */
    public function ofProducts(array $productIds, array $names, bool $firstOnly = false): array
    {
        $renditions = new ImageRenditions();
        $byProduct  = [];

        foreach (model(ProductImageModel::class, false)->ofProducts($productIds) as $image) {
            if ($firstOnly && isset($byProduct[$image->product_id])) {
                continue;
            }

            $alt  = trim((string) $image->alt);
            $view = self::view((int) $image->id, $image->path, $image->width, $image->height, $image->has_webp, $image->variant_id, $alt !== '' ? $alt : ($names[$image->product_id] ?? ''), $renditions, ...self::badgeOf($image->kind));

            if ($view instanceof ImageView) {
                $byProduct[$image->product_id][] = $view;
            }
        }

        return $byProduct;
    }

    /**
     * The view of one stored image file, product or category alike; null
     * when the file is too small for any rendition.
     */
    public static function view(int $id, string $path, int $width, int $height, bool $hasWebp, ?int $variantId, string $alt, ImageRenditions $renditions, ?string $badge = null, ?string $badgeHint = null): ?ImageView
    {
        $widths = $renditions->widths($width);

        if ($widths === []) {
            return null;
        }

        $largest = $widths[count($widths) - 1];
        $middle  = $widths[intdiv(count($widths), 2)];

        return new ImageView(
            $id,
            $alt,
            $largest,
            ImageRenditions::heightFor($largest, $width, $height),
            $variantId,
            $renditions->srcset($path, $width, ImageRenditions::JPEG),
            $hasWebp ? $renditions->srcset($path, $width, ImageRenditions::WEBP) : null,
            $renditions->url($path, $middle, ImageRenditions::JPEG),
            $renditions->url($path, $largest, ImageRenditions::JPEG),
            $renditions->url($path, $widths[0], ImageRenditions::JPEG),
            $widths[0],
            ImageRenditions::heightFor($widths[0], $width, $height),
            $badge,
            $badgeHint,
        );
    }

    /**
     * The badge and its explanation a product image of this kind carries on
     * the storefront: a customer must be able to tell a rendering or an
     * AI-edited photo from a plain photo.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function badgeOf(string $kind): array
    {
        return match ($kind) {
            ProductImage::RENDER    => [lang('Shop.gallery.render'), lang('Shop.gallery.renderHint')],
            ProductImage::AI_EDITED => [lang('Shop.gallery.ai'), lang('Shop.gallery.aiHint')],
            default                 => [null, null],
        };
    }
}
