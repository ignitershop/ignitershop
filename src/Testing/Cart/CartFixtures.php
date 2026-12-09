<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Cart;

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Payments\Database\Seeds\PaymentMethodSeeder;
use IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use IgniterShop\Users\Models\UserModel;

/**
 * Catalog data and request helpers for the Cart tests. For classes
 * extending IgniterShop\Testing\DatabaseTestCase.
 */
trait CartFixtures
{
    protected function seedShop(): void
    {
        $this->seed(TaxRatesSeeder::class);
        $this->seed(ShippingMethodSeeder::class);
        $this->seed(PaymentMethodSeeder::class);
    }

    /**
     * An active product with one default variant; returns the variant id.
     *
     * @param array<string, mixed> $variant extra variant fields (stock_on_hand, track_stock, …)
     */
    protected function makeVariant(string $sku, int $priceGross, array $variant = [], string $taxClass = 'standard', string $status = 'active'): int
    {
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => $taxClass]);

        $productId = (new ProductService())->create(
            ['tax_class_id' => $taxClassId, 'status' => $status],
            [Locales::default() => ['name' => 'Produkt ' . $sku], Locales::second() => ['name' => 'Product ' . $sku]],
            array_merge(['sku' => $sku, 'price_gross' => $priceGross, 'stock_on_hand' => 10, 'track_stock' => 0], $variant),
        );

        $variantId = model(ProductVariantModel::class, false)->defaultFor($productId)?->id;
        $this->assertIsInt($variantId);

        return $variantId;
    }

    protected function makeUser(): User
    {
        /** @var User $user */
        $user = fake(UserModel::class);

        return $user;
    }

    /**
     * Makes the next request carry the cart cookie.
     */
    protected function withCartCookie(?string $publicId): void
    {
        $request = service('incomingrequest', null, false);
        $request->setGlobal('cookie', $publicId === null ? [] : ['cart' => $publicId]);
        Services::injectMock('request', $request);
    }
}
