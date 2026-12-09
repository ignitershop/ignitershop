<?php

declare(strict_types=1);

namespace Tests\Database\Discounts;

use IgniterShop\Cart\Data\AppliedDiscount;
use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Cart\Data\DiscountResult;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Exceptions\CartException;
use IgniterShop\Cart\Exceptions\DiscountUnavailableException;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Discounts\Services\DiscountUsage;
use IgniterShop\Invoices\Services\InvoiceService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Services\OrderPlacementService;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Invoices\InvoiceFixtures;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Discounts\DiscountFixtures;

/**
 * Discounts through the real provider: coupons on the cart, automatic
 * discounts, the snapshot and usage at order placement, limits, release on
 * cancel and the invoice lines.
 *
 * @internal
 */
final class DiscountPlacementTest extends DatabaseTestCase
{
    use CartFixtures;
    use DiscountFixtures;
    use InvoiceFixtures;
    use OrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useTemporaryInvoiceStorage();
        helper('money');
    }

    protected function tearDown(): void
    {
        $this->forgetSeller();
        $this->restoreInvoiceStorage();

        parent::tearDown();
    }

    public function testCouponIsCaseInsensitiveAndAnInvalidOneIsNotStored(): void
    {
        $this->makeDiscount(['code' => 'WELCOME10'], name: 'Uvítacia zľava');
        $cart    = $this->cartWith([$this->makeVariant('A-1', 2000) => 1]);
        $service = new CartService();

        $cart = $service->applyCoupon($cart, ' welcome10 ');
        $this->assertSame('WELCOME10', $cart->coupon_code);

        $totals = (new CartCalculator())->calculate($cart);
        $this->assertSame(200, $totals->discountGross);
        $this->assertSame('WELCOME10', $totals->appliedCouponCode());
        $this->assertSame('Uvítacia zľava', $totals->discounts[0]['name']);

        try {
            $service->applyCoupon($cart, 'NOPE');
            $this->fail('An unknown code must be refused.');
        } catch (CartException $e) {
            $this->assertSame(lang('Discounts.errors.invalid'), $e->getErrors()['coupon_code']);
        }

        $this->seeInDatabase('carts', ['id' => $cart->id, 'coupon_code' => 'WELCOME10']);
    }

    public function testCouponConditionsGiveClearErrors(): void
    {
        $this->makeDiscount(['code' => 'BIG', 'min_goods_gross' => 5000]);
        $this->makeDiscount(['code' => 'OLD', 'ends_at' => '2020-01-01 00:00:00']);
        $this->makeDiscount(['code' => 'MEMBERS', 'logged_in_only' => 1]);
        $this->makeDiscount(['code' => 'GONE', 'usage_limit' => 1, 'used_count' => 1]);

        $cart = $this->cartWith([$this->makeVariant('A-1', 2000) => 1]);

        foreach (['BIG' => 'minimum', 'OLD' => 'expired', 'MEMBERS' => 'loginRequired', 'GONE' => 'usedUp'] as $code => $key) {
            try {
                (new CartService())->applyCoupon($cart, $code);
                $this->fail($code . ' must be refused.');
            } catch (CartException $e) {
                $expected = $key === 'minimum' ? lang('Discounts.errors.minimum', [format_money(5000)]) : lang('Discounts.errors.' . $key);
                $this->assertSame($expected, $e->getErrors()['coupon_code'], $code);
            }
        }
    }

    public function testBestAutomaticDiscountAppliesAndACouponReplacesIt(): void
    {
        $this->makeDiscount(['value' => 500], name: 'Päť');
        $this->makeDiscount(['value' => 2000], name: 'Dvadsať');
        $this->makeDiscount(['code' => 'SMALL', 'type' => 'fixed_amount', 'value' => 100], name: 'Kód');

        $cart   = $this->cartWith([$this->makeVariant('A-1', 2000) => 1]);
        $totals = (new CartCalculator())->calculate($cart);

        $this->assertCount(1, $totals->discounts);
        $this->assertSame('Dvadsať', $totals->discounts[0]['name']);
        $this->assertSame(400, $totals->discountGross);

        $cart   = (new CartService())->applyCoupon($cart, 'small');
        $totals = (new CartCalculator())->calculate($cart);

        $this->assertCount(1, $totals->discounts);
        $this->assertSame('SMALL', $totals->discounts[0]['code']);
        $this->assertSame(100, $totals->discountGross);
    }

    public function testPlacementStoresTheSnapshotAndCountsTheUse(): void
    {
        $this->vatPayerSeller();
        $standard = $this->makeVariant('A-1', 1000);
        $reduced  = $this->makeVariant('B-1', 1250, [], 'reduced');
        $id       = $this->makeDiscount(['code' => 'ONLYB', 'type' => 'fixed_amount', 'value' => 300], [$this->productOf($reduced)], name: 'Na B');

        $cart  = (new CartService())->applyCoupon($this->cartWith([$standard => 2, $reduced => 1]), 'ONLYB');
        $order = (new OrderPlacementService())->place($cart, $this->checkoutData());

        $this->assertSame(300, $order->discount_gross);
        $this->assertSame('ONLYB', $order->coupon_code);
        $this->assertSame(2000 + 1250 + $order->shipping_gross + $order->payment_fee_gross - 300, $order->total_gross);
        $this->assertSame(self::sortedKeys([[
            'id'             => $id,
            'name'           => 'Na B',
            'code'           => 'ONLYB',
            'type'           => 'fixed_amount',
            'gross'          => 300,
            'shipping_gross' => 0,
            'rates'          => [['rate' => '19.00', 'gross' => 300, 'vat' => 48]],
        ]]), self::sortedKeys($order->discounts ?? []));

        $items = model(OrderItemModel::class, false)->where('order_id', $order->id)->orderBy('id')->findAll();
        $this->assertSame([0, 300], array_map(static fn ($item): int => $item->discount_gross, $items));

        $this->seeInDatabase('discount_usages', ['discount_id' => $id, 'order_id' => $order->id, 'amount_gross' => 300, 'code' => 'ONLYB']);
        $this->seeInDatabase('discounts', ['id' => $id, 'used_count' => 1]);

        // The invoice repeats the order: one discount line at 19 %, the
        // breakdown equal to the order's.
        $invoice   = (new InvoiceService())->issueForOrder($order);
        $discounts = array_values(array_filter($invoice->data['lines'], static fn (array $line): bool => $line['kind'] === 'discount'));
        $this->assertCount(1, $discounts);
        $this->assertSame(['19.00', -300, -48, 'Na B (ONLYB)'], [$discounts[0]['vat_rate'], $discounts[0]['gross'], $discounts[0]['vat'], $discounts[0]['name']]);
        $this->assertSame(
            self::sortedKeys($order->vat_breakdown ?? []),
            self::sortedKeys(array_map(static fn (array $row): array => ['rate' => $row['rate'], 'gross' => $row['gross'], 'net' => $row['taxable'], 'vat' => $row['vat']], $invoice->data['vat_breakdown'])),
        );
    }

    public function testFreeShippingCouponZeroesShipping(): void
    {
        $this->makeDiscount(['code' => 'SHIPFREE', 'type' => 'free_shipping', 'value' => 0]);

        $cart  = (new CartService())->applyCoupon($this->cartWith([$this->makeVariant('A-1', 1000) => 1]), 'SHIPFREE');
        $order = (new OrderPlacementService())->place($cart, $this->checkoutData());

        $this->assertSame(0, $order->shipping_gross);
        $this->assertSame(0, $order->discount_gross);
        $this->assertGreaterThan(0, $order->discounts[0]['shipping_gross'] ?? 0);
        $this->assertSame(1000 + $order->payment_fee_gross, $order->total_gross);
    }

    public function testTheLastUseCannotBeTakenTwice(): void
    {
        $id      = $this->makeDiscount(['code' => 'ONCE', 'usage_limit' => 1]);
        $variant = $this->makeVariant('A-1', 2000);

        $first  = (new CartService())->applyCoupon($this->cartWith([$variant => 1]), 'ONCE');
        $second = (new CartService())->applyCoupon($this->cartWith([$variant => 1]), 'ONCE');

        $this->placeCart($first, 'first@example.com');

        try {
            $this->placeCart($second, 'second@example.com');
            $this->fail('The used-up coupon must fail the placement.');
        } catch (OrderException $e) {
            $this->assertSame(lang('Discounts.errors.usedUp'), $e->getErrors()['coupon_code']);
        }

        $this->seeInDatabase('discounts', ['id' => $id, 'used_count' => 1]);
        $this->seeNumRecords(1, 'discount_usages', ['discount_id' => $id]);
    }

    public function testRedeemChecksTheLimitAgainUnderTheLock(): void
    {
        // Another order took the last use after this cart was priced.
        $id      = $this->makeDiscount(['code' => 'RACE', 'usage_limit' => 1, 'used_count' => 1]);
        $result  = new DiscountResult([new AppliedDiscount($id, 'Race', 'RACE', 'percentage', [1 => 100])]);
        $context = new DiscountContext([], new CartSummary(1000, 0, 1, 'SK'), email: 'a@example.com');

        $this->expectException(DiscountUnavailableException::class);
        (new DiscountUsage())->redeem($result, $this->insertOrderRow(), $context);
    }

    public function testPerCustomerLimitAndFirstOrderOnly(): void
    {
        $this->makeDiscount(['code' => 'ONEEACH', 'usage_limit_per_customer' => 1]);
        $this->makeDiscount(['code' => 'NEWBIE', 'first_order_only' => 1]);
        $variant = $this->makeVariant('A-1', 2000);

        $this->placeCart((new CartService())->applyCoupon($this->cartWith([$variant => 1]), 'ONEEACH'), 'jana@example.com');

        foreach (['ONEEACH' => 'alreadyUsed', 'NEWBIE' => 'firstOrderOnly'] as $code => $key) {
            $cart = (new CartService())->applyCoupon($this->cartWith([$variant => 1]), $code);

            try {
                // Same customer, the e-mail typed differently.
                $this->placeCart($cart, 'JANA@example.com');
                $this->fail($code . ' must be refused for this customer.');
            } catch (OrderException $e) {
                $this->assertSame(lang('Discounts.errors.' . $key), $e->getErrors()['coupon_code'], $code);
            }
        }

        // Another customer may use both.
        $this->placeCart((new CartService())->applyCoupon($this->cartWith([$variant => 1]), 'NEWBIE'), 'eva@example.com');
    }

    public function testPerCustomerLimitCountsGuestAndAccountOrdersOfTheSameEmail(): void
    {
        $this->makeDiscount(['code' => 'ONEEACH', 'usage_limit_per_customer' => 1]);
        $variant = $this->makeVariant('A-1', 2000);
        $user    = $this->makeUser();
        model(CustomerModel::class, false)->insert(['email' => 'jana@example.com', 'user_id' => $user->id]);

        // A guest order with the account's e-mail gets its own customer,
        $guest = $this->placeCart((new CartService())->applyCoupon($this->cartWith([$variant => 1]), 'ONEEACH'), 'jana@example.com');
        $this->seeInDatabase('customers', ['id' => $guest->customer_id, 'user_id' => null]);

        // but the use still counts for the signed-in account with that e-mail.
        $cart = (new CartService())->applyCoupon($this->cartWith([$variant => 1]), 'ONEEACH');

        try {
            (new OrderPlacementService())->place($cart, $this->checkoutData(['email' => 'jana@example.com', 'userId' => (int) $user->id]));
            $this->fail('ONEEACH must be refused for the account.');
        } catch (OrderException $e) {
            $this->assertSame(lang('Discounts.errors.alreadyUsed'), $e->getErrors()['coupon_code']);
        }
    }

    public function testPerCustomerLimitCountsAnAccountOrderForALaterGuestOrder(): void
    {
        $this->makeDiscount(['code' => 'ONEEACH', 'usage_limit_per_customer' => 1]);
        $variant = $this->makeVariant('A-1', 2000);
        $user    = $this->makeUser();
        model(CustomerModel::class, false)->insert(['email' => 'jana@example.com', 'user_id' => $user->id]);

        $cart = (new CartService())->applyCoupon($this->cartWith([$variant => 1]), 'ONEEACH');
        (new OrderPlacementService())->place($cart, $this->checkoutData(['email' => 'jana@example.com', 'userId' => (int) $user->id]));

        try {
            $this->placeCart((new CartService())->applyCoupon($this->cartWith([$variant => 1]), 'ONEEACH'), 'jana@example.com');
            $this->fail('ONEEACH must be refused for the guest order with the same e-mail.');
        } catch (OrderException $e) {
            $this->assertSame(lang('Discounts.errors.alreadyUsed'), $e->getErrors()['coupon_code']);
        }
    }

    public function testCancellingAnOrderGivesTheUseBack(): void
    {
        $id    = $this->makeDiscount(['code' => 'BACK', 'usage_limit' => 1]);
        $order = $this->placeCart((new CartService())->applyCoupon($this->cartWith([$this->makeVariant('A-1', 2000) => 1]), 'BACK'), 'a@example.com');

        $this->seeInDatabase('discounts', ['id' => $id, 'used_count' => 1]);

        (new OrderStatus())->cancel($order);
        (new DiscountUsage())->release($order->id);

        $this->seeInDatabase('discounts', ['id' => $id, 'used_count' => 0]);
        $this->dontSeeInDatabase('discount_usages', ['order_id' => $order->id, 'released_at' => null]);
    }

    private function placeCart(Cart $cart, string $email): Order
    {
        return (new OrderPlacementService())->place($cart, $this->checkoutData(['email' => $email]));
    }
}
