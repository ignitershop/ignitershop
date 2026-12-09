<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Libraries;

use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Inquiries\Data\InquiryProduct;
use IgniterShop\Inquiries\Data\InquiryVariant;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\ProductView;

/**
 * Active products as request types and forms need them (InquiryProduct),
 * so a type never depends on the storefront's own view models.
 */
class InquiryProducts
{
    /**
     * The active product in the given language, or null.
     */
    public function find(int $productId, string $locale): ?InquiryProduct
    {
        $product = $productId > 0 ? model(ProductModel::class, false)->find($productId) : null;

        if (! $product instanceof Product || ! $product->isActive()) {
            return null;
        }

        $view = (new StorefrontCatalog())->product($productId, $locale);

        if (! $view instanceof ProductView) {
            return null;
        }

        $variants = [];

        foreach ($view->variants as $variant) {
            $variants[] = new InquiryVariant(
                id: $variant->id,
                label: $variant->label,
                priceGross: $variant->price->priceGross,
                leadTimeDays: $variant->leadTimeDays,
                personalized: $variant->personalized,
            );
        }

        return new InquiryProduct(
            id: $view->id,
            name: $view->name,
            slug: $view->slug,
            variants: $variants,
            image: $view->images[0] ?? null,
        );
    }
}
