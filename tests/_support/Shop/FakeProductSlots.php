<?php

declare(strict_types=1);

namespace Tests\Support\Shop;

use IgniterShop\Shop\Data\ProductPageContext;

/**
 * Cells an add-on would register in the product page slots; each shows
 * what it was given.
 */
final class FakeProductSlots
{
    public function details(ProductPageContext $product): string
    {
        return '<div data-fake-details="' . $product->productId . '">' . esc((string) $product->value('fake', 'motto', '')) . '</div>';
    }

    public function buy(ProductPageContext $product): string
    {
        return '<a data-fake-buy href="#" data-variants="' . esc(implode(',', $product->personalizedVariantIds), 'attr') . '">Personalise</a>';
    }

    public function facts(ProductPageContext $product): string
    {
        return '<section data-fake-facts="' . ($product->isPersonalizedOnly ? 'only' : 'some') . '"></section>';
    }
}
