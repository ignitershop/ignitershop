<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Cells;

use IgniterShop\Wishlist\Services\WishlistService;

/**
 * The heart on product cards and the product page, and the wishlist link
 * in the storefront header. The Shop domain renders them by name with
 * view_cell(), so the Shop does not depend on it.
 *
 * Whether a product is saved comes from one query per request
 * (WishlistService::savedProductIds()), however many cards a page has.
 *
 * @internal
 */
final class WishlistButton
{
    /**
     * @param array{productId: int|string, name?: string, variantId?: int|string|null, context?: string} $params
     */
    public function render(array $params): string
    {
        $service   = new WishlistService();
        $productId = (int) $params['productId'];
        $variantId = $params['variantId'] ?? null;
        $context   = $params['context'] ?? 'card';

        return view('IgniterShop\Wishlist\Views\Shop\_button', [
            'productId' => $productId,
            'variantId' => $variantId === null || $variantId === '' ? null : (int) $variantId,
            'name'      => (string) ($params['name'] ?? ''),
            'saved'     => $service->isAvailable() && $service->isSaved($productId),
            'context'   => $context === 'page' ? 'page' : 'card',
            'available' => $service->isAvailable(),
            'message'   => null,
            'error'     => null,
            'refresh'   => false,
        ], ['saveData' => false]);
    }

    /**
     * The heart with the count in the header, next to the cart. Shown to
     * everyone who may keep a list.
     */
    public function header(): string
    {
        $service = new WishlistService();

        if (! $service->isAvailable()) {
            return '';
        }

        return view('IgniterShop\Wishlist\Views\Shop\_header_link', ['count' => $service->count()], ['saveData' => false]);
    }
}
