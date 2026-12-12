<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Orders;

use CodeIgniter\I18n\Time;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Orders\Data\CheckoutData;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Services\OrderPlacementService;
use IgniterShop\Testing\Payments\BankAccount;
use Michalsn\CodeIgniterUuid\Uuid;

/**
 * Order data for tests. For classes extending IgniterShop\Testing\DatabaseTestCase.
 */
trait OrderFixtures
{
    /**
     * A bare order row (no items, no payment), for tests that only need an
     * order to point at, e.g. carts.order_id.
     */
    protected function insertOrderRow(string $email = 'order@example.com'): int
    {
        $db  = db_connect();
        $now = Time::now()->toDateTimeString();

        $db->table('customers')->insert(['email' => $email, 'created_at' => $now, 'updated_at' => $now]);
        $customerId = $db->insertID();
        $number     = (string) random_int(1_000_000_000, 9_999_999_999);

        $db->table('orders')->insert([
            'public_id'            => (new Uuid())->ulid()->toBase32(),
            'number'               => $number,
            'customer_id'          => $customerId,
            'email'                => $email,
            'locale'               => config('App')->defaultLocale,
            'vat_breakdown'        => '[]',
            'billing_address'      => '{}',
            'shipping_method_code' => 'courier',
            'shipping_method_name' => 'Courier',
            'payment_method_code'  => 'bank_transfer',
            'payment_method_name'  => 'Bank transfer',
            'terms_version'        => 'test',
            'terms_accepted_at'    => $now,
            'placed_at'            => $now,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);

        return $db->insertID();
    }

    /**
     * A cart with the given lines, not yet ordered.
     *
     * @param array<int, int> $lines variant id => quantity
     */
    protected function cartWith(array $lines): Cart
    {
        $service = new CartService();
        $cart    = $service->create();

        foreach ($lines as $variantId => $quantity) {
            $service->addItem($cart, $variantId, $quantity);
        }

        $cart = model(CartModel::class, false)->find($cart->id);
        assert($cart instanceof Cart);

        return $cart;
    }

    /**
     * Places an order for the given lines (shop seeded, courier and bank
     * transfer by default, with a sample IBAN when the shop has none).
     *
     * @param array<int, int>      $lines     variant id => quantity
     * @param array<string, mixed> $overrides CheckoutData arguments
     */
    protected function placeOrder(array $lines, array $overrides = []): Order
    {
        return (new OrderPlacementService())->place($this->cartWith($lines), $this->checkoutData($overrides));
    }

    /**
     * Valid checkout input; override any argument by name.
     *
     * @param array<string, mixed> $overrides constructor arguments of CheckoutData
     */
    protected function checkoutData(array $overrides = []): CheckoutData
    {
        $address = [
            'name'         => 'Jana Nováková',
            'street'       => 'Main Street 1',
            'city'         => 'Springfield',
            'zip'          => '12345',
            'country_code' => 'SK',
        ];

        $arguments = array_merge([
            'email'              => 'Jana@Example.com',
            'phone'              => '+1 202 555 0123',
            'firstName'          => 'Jana',
            'lastName'           => 'Nováková',
            'billingAddress'     => $address,
            'shippingAddress'    => $address,
            'shippingMethodCode' => 'courier',
            'paymentMethodCode'  => 'bank_transfer',
            'termsVersion'       => '2026-11-19',
            'termsAccepted'      => true,
            'ipAddress'          => '203.0.113.7',
            'locale'             => config('App')->defaultLocale,
        ], $overrides);

        // Bank transfer is not offered without an IBAN, and a shop's config
        // has none: give the test one unless the shop already has an account.
        if ($arguments['paymentMethodCode'] === 'bank_transfer') {
            BankAccount::ensure();
        }

        return new CheckoutData(...$arguments);
    }
}
