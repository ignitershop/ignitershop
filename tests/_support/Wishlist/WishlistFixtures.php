<?php

declare(strict_types=1);

namespace Tests\Support\Wishlist;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;
use IgniterShop\Wishlist\Entities\Wishlist;
use IgniterShop\Wishlist\Services\WishlistService;

/**
 * Products, customers and lists for the Wishlist tests. Needs CartFixtures
 * (makeVariant, makeUser) and IgniterShop\Testing\DatabaseTestCase.
 */
trait WishlistFixtures
{
    /**
     * An active product; returns its id.
     */
    protected function makeProduct(string $sku, int $priceGross = 1990, string $status = 'active'): int
    {
        $variant = model(ProductVariantModel::class, false)->find($this->makeVariant($sku, $priceGross, status: $status));

        return (int) $variant->product_id;
    }

    /**
     * A customer record of the user, with or without marketing consent.
     */
    protected function customerOf(User $user, bool $consent, bool $anonymised = false): int
    {
        $id = model(CustomerModel::class, false)->insert([
            'user_id'              => $user->id,
            'email'                => 'customer-' . $user->id . '@example.com',
            'first_name'           => 'Jana',
            'marketing_consent_at' => $consent ? Time::now()->toDateTimeString() : null,
            'anonymised_at'        => $anonymised ? Time::now()->toDateTimeString() : null,
        ]);
        $this->assertIsInt($id);

        return $id;
    }

    /**
     * A list holding the products: the user's, or a guest's when null.
     *
     * @param list<int> $productIds
     */
    protected function listWith(?User $user, array $productIds): Wishlist
    {
        $service  = new WishlistService(config: $this->wishlistConfig());
        $wishlist = $service->create($user?->id === null ? null : (int) $user->id);

        foreach ($productIds as $productId) {
            $service->add($wishlist, $productId);
        }

        return $wishlist;
    }

    protected function wishlistConfig(): WishlistConfig
    {
        return clone config(WishlistConfig::class);
    }

    /**
     * Makes the next request carry the guest wishlist cookie.
     */
    protected function withWishlistCookie(?string $publicId): void
    {
        $request = service('incomingrequest', null, false);
        $request->setGlobal('cookie', $publicId === null ? [] : ['wishlist' => $publicId]);
        Services::injectMock('request', $request);
        WishlistService::clearCache();
    }
}
