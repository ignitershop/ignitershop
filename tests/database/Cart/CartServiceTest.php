<?php

declare(strict_types=1);

namespace Tests\Database\Cart;

use CodeIgniter\Cookie\Cookie;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Exceptions\CartException;
use IgniterShop\Cart\Exceptions\CartItemNotFoundException;
use IgniterShop\Cart\Libraries\StockPolicy;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Services\PriceTiers;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;

/**
 * @internal
 */
final class CartServiceTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;

    private CartService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->service = new CartService();
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testAPersonalizedVariantNeverGoesIntoTheCartDirectly(): void
    {
        $variantId = $this->makeVariant('PERS-1', 2500, ['availability' => 'personalized']);
        $service   = new CartService();
        $cart      = $service->create();

        try {
            $service->addItem($cart, $variantId, 1);
            $this->fail('A personalised variant was added to the cart');
        } catch (CartException $e) {
            $this->assertSame(lang('Cart.errors.personalization'), $e->getErrors()['variant_id']);
        }

        $this->dontSeeInDatabase('cart_items', ['variant_id' => $variantId]);
    }

    public function testCreateGivesAUlidPublicId(): void
    {
        $cart = $this->service->create();

        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $cart->public_id);
        $this->assertNull($cart->user_id);
        $this->assertNull($cart->order_id);
    }

    public function testCurrentOrCreateCreatesLazilyAndSetsCookie(): void
    {
        $this->assertNull($this->service->current());
        $this->seeNumRecords(0, 'carts', []);

        $cart = $this->service->currentOrCreate();

        $this->seeNumRecords(1, 'carts', []);
        $cookie = service('response')->getCookie('cart');
        $this->assertNotNull($cookie);
        $this->assertInstanceOf(Cookie::class, $cookie);
        $this->assertSame($cart->public_id, $cookie->getValue());
        $this->assertTrue($cookie->isHTTPOnly());
        $this->assertSame('Lax', $cookie->getSameSite());
    }

    public function testCurrentFindsCartFromCookie(): void
    {
        $cart = $this->service->create();
        $this->withCartCookie($cart->public_id);

        $this->assertSame($cart->id, (new CartService())->current()?->id);
    }

    public function testCurrentIgnoresMalformedCookieAndOrderedCart(): void
    {
        $cart = $this->service->create();
        model(CartModel::class, false)->update($cart->id, ['order_id' => $this->insertOrderRow()]);

        $this->withCartCookie($cart->public_id);
        $this->assertNull((new CartService())->current());

        $this->withCartCookie((string) $cart->id);
        $this->assertNull((new CartService())->current());
    }

    public function testGuestCannotOpenAUsersCartWithItsCookie(): void
    {
        $cart = $this->service->create((int) $this->makeUser()->id);
        $this->withCartCookie($cart->public_id);

        $this->assertNull((new CartService())->current());
    }

    public function testAddCreatesItemAndSumsTheSameVariant(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $cart      = $this->service->create();

        $first  = $this->service->addItem($cart, $variantId, 2);
        $second = $this->service->addItem($cart, $variantId, 3);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(5, $second->quantity);
        $this->seeNumRecords(1, 'cart_items', ['cart_id' => $cart->id]);
    }

    public function testAddRefusesUnknownInactiveAndDeletedVariants(): void
    {
        $cart     = $this->service->create();
        $draft    = $this->makeVariant('D-1', 1000, status: 'draft');
        $archived = $this->makeVariant('R-1', 1000, status: 'archived');
        $deleted  = $this->makeVariant('X-1', 1000);
        model(ProductVariantModel::class, false)->delete($deleted);

        foreach ([999999, $draft, $archived, $deleted] as $variantId) {
            try {
                $this->service->addItem($cart, $variantId);
                $this->fail('Expected CartException for variant ' . $variantId);
            } catch (CartException $e) {
                $this->assertArrayHasKey('variant_id', $e->getErrors());
            }
        }

        $this->seeNumRecords(0, 'cart_items', []);
    }

    public function testAddRefusesQuantityOutOfRange(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $cart      = $this->service->create();

        foreach ([0, -1, StockPolicy::MAX_QUANTITY + 1] as $quantity) {
            try {
                $this->service->addItem($cart, $variantId, $quantity);
                $this->fail('Expected CartException for quantity ' . $quantity);
            } catch (CartException $e) {
                $this->assertArrayHasKey('quantity', $e->getErrors());
            }
        }

        $this->service->addItem($cart, $variantId, StockPolicy::MAX_QUANTITY);
        $this->expectException(CartException::class);
        $this->service->addItem($cart, $variantId, 1);
    }

    public function testAddRespectsTrackedStock(): void
    {
        $tracked   = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 2]);
        $backorder = $this->makeVariant('B-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 0, 'allow_backorder' => 1]);
        $untracked = $this->makeVariant('U-1', 1000, ['track_stock' => 0, 'stock_on_hand' => 0]);
        $soldOut   = $this->makeVariant('S-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 0]);
        $cart      = $this->service->create();

        $this->service->addItem($cart, $tracked, 2);

        try {
            $this->service->addItem($cart, $tracked, 1);
            $this->fail('Expected CartException for stock');
        } catch (CartException $e) {
            $this->assertSame(lang('Cart.errors.stock', [2]), $e->getErrors()['quantity']);
        }

        try {
            $this->service->addItem($cart, $soldOut, 1);
            $this->fail('Expected CartException for sold out');
        } catch (CartException $e) {
            $this->assertSame(lang('Cart.errors.outOfStock'), $e->getErrors()['quantity']);
        }

        $this->assertSame(5, $this->service->addItem($cart, $backorder, 5)->quantity);
        $this->assertSame(7, $this->service->addItem($cart, $untracked, 7)->quantity);
    }

    public function testUpdateAndRemoveOwnItems(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $cart      = $this->service->create();
        $item      = $this->service->addItem($cart, $variantId, 1);

        $this->assertSame(4, $this->service->updateItem($cart, $item->id, 4)->quantity);

        $this->service->removeItem($cart, $item->id);
        $this->dontSeeInDatabase('cart_items', ['id' => $item->id]);
    }

    public function testItemIdsAreScopedToTheCart(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $mine      = $this->service->create();
        $theirs    = $this->service->create();
        $item      = $this->service->addItem($theirs, $variantId, 2);

        try {
            $this->service->updateItem($mine, $item->id, 5);
            $this->fail('Expected CartItemNotFoundException on update');
        } catch (CartItemNotFoundException) {
            // expected
        }

        try {
            $this->service->removeItem($mine, $item->id);
            $this->fail('Expected CartItemNotFoundException on remove');
        } catch (CartItemNotFoundException) {
            // expected
        }

        $this->seeInDatabase('cart_items', ['id' => $item->id, 'cart_id' => $theirs->id, 'quantity' => 2]);
    }

    public function testOrderedCartCannotChange(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $cart      = $this->service->create();
        model(CartModel::class, false)->update($cart->id, ['order_id' => $this->insertOrderRow()]);
        $cart = model(CartModel::class, false)->find($cart->id);
        $this->assertInstanceOf(Cart::class, $cart);

        $this->expectException(CartException::class);
        $this->service->addItem($cart, $variantId);
    }

    public function testShippingAndPaymentMethodsAreChecked(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $cart      = $this->service->create();
        $this->service->addItem($cart, $variantId);

        $cart = $this->service->setShippingMethod($cart, 'courier');
        $cart = $this->service->setPaymentMethod($cart, 'cash_on_delivery');

        $this->assertSame('courier', $cart->shipping_method_code);
        $this->assertSame('cash_on_delivery', $cart->payment_method_code);

        try {
            $this->service->setShippingMethod($cart, 'teleport');
            $this->fail('Expected CartException for shipping');
        } catch (CartException $e) {
            $this->assertArrayHasKey('shipping_method_code', $e->getErrors());
        }

        $this->expectException(CartException::class);
        $this->service->setPaymentMethod($cart, 'barter');
    }

    public function testChoosingPickupClearsCashOnDelivery(): void
    {
        $cart = $this->service->create();
        $this->service->addItem($cart, $this->makeVariant('A-1', 1000));
        $cart = $this->service->setShippingMethod($cart, 'courier');
        $cart = $this->service->setPaymentMethod($cart, 'cash_on_delivery');

        $cart = $this->service->setShippingMethod($cart, 'pickup');

        $this->assertSame('pickup', $cart->shipping_method_code);
        $this->assertNull($cart->payment_method_code);
    }

    public function testChangingShippingKeepsAnAllowedPayment(): void
    {
        $cart = $this->service->create();
        $this->service->addItem($cart, $this->makeVariant('A-1', 1000));
        $cart = $this->service->setPaymentMethod($cart, 'bank_transfer');

        $cart = $this->service->setShippingMethod($cart, 'pickup');

        $this->assertSame('bank_transfer', $cart->payment_method_code);
    }

    public function testAPaymentNotAllowedWithTheChosenShippingIsRefused(): void
    {
        $cart = $this->service->create();
        $this->service->addItem($cart, $this->makeVariant('A-1', 1000));
        $cart = $this->service->setShippingMethod($cart, 'pickup');

        try {
            $this->service->setPaymentMethod($cart, 'cash_on_delivery');
            $this->fail('Cash on delivery was accepted with pickup.');
        } catch (CartException $e) {
            $this->assertArrayHasKey('payment_method_code', $e->getErrors());
        }

        $this->seeInDatabase('carts', ['id' => $cart->id, 'payment_method_code' => null]);
    }

    public function testCalculatorIgnoresAPaymentNotAllowedWithTheShipping(): void
    {
        $cart = $this->service->create();
        $this->service->addItem($cart, $this->makeVariant('A-1', 1000));
        // A combination saved behind the service's back (or by an old rule).
        $this->db->table('carts')->where('id', $cart->id)->update(['shipping_method_code' => 'pickup', 'payment_method_code' => 'cash_on_delivery']);
        $cart = model(CartModel::class, false)->find($cart->id);
        $this->assertInstanceOf(Cart::class, $cart);

        $totals = (new CartCalculator())->calculate($cart);

        $this->assertSame('pickup', $totals->shipping?->code);
        $this->assertNull($totals->payment);
        $this->assertSame(0, $totals->paymentFeeGross);
        $this->assertSame(1000, $totals->totalGross);
    }

    public function testEmailCouponAndAddressesAreStored(): void
    {
        $cart = $this->service->create();

        $cart = $this->service->setEmail($cart, '  Jana@Example.COM ');
        $cart = $this->service->setCouponCode($cart, ' welcome10 ');
        $cart = $this->service->setShippingAddress($cart, [
            'name'         => 'Jana Nováková',
            'street'       => 'Main Street 1',
            'city'         => 'Riverside',
            'zip'          => '23456',
            'country_code' => 'sk',
            'unexpected'   => 'dropped',
        ]);

        $this->assertSame('jana@example.com', $cart->email);
        $this->assertSame('WELCOME10', $cart->coupon_code);
        $this->assertSame('SK', $cart->shippingCountry());
        $this->assertIsArray($cart->shipping_address);
        $this->assertSame('Riverside', $cart->shipping_address['city']);
        $this->assertArrayNotHasKey('unexpected', $cart->shipping_address);

        try {
            $this->service->setBillingAddress($cart, ['name' => 'Jana']);
            $this->fail('Expected CartException for address');
        } catch (CartException $e) {
            $this->assertArrayHasKey('street', $e->getErrors());
        }

        $this->expectException(CartException::class);
        $this->service->setEmail($cart, 'not-an-email');
    }

    public function testMergeSumsQuantitiesCapsByStockAndDeletesGuestCart(): void
    {
        $user    = $this->makeUser();
        $limited = $this->makeVariant('L-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 4]);
        $free    = $this->makeVariant('F-1', 500);
        $onlyMe  = $this->makeVariant('G-1', 700);

        $userCart = $this->service->create((int) $user->id);
        $this->service->addItem($userCart, $limited, 3);
        $this->service->addItem($userCart, $free, 1);

        $guest = $this->service->create();
        $this->service->addItem($guest, $limited, 3);
        $this->service->addItem($guest, $free, 2);
        $this->service->addItem($guest, $onlyMe, 1);
        $guest = $this->service->setPaymentMethod($guest, 'bank_transfer');

        $merged = $this->service->mergeIntoUser((int) $user->id, $guest);

        $this->assertInstanceOf(Cart::class, $merged);
        $this->assertSame($userCart->id, $merged->id);
        $this->assertSame('bank_transfer', $merged->payment_method_code);
        $this->seeInDatabase('cart_items', ['cart_id' => $userCart->id, 'variant_id' => $limited, 'quantity' => 4]);
        $this->seeInDatabase('cart_items', ['cart_id' => $userCart->id, 'variant_id' => $free, 'quantity' => 3]);
        $this->seeInDatabase('cart_items', ['cart_id' => $userCart->id, 'variant_id' => $onlyMe, 'quantity' => 1]);
        $this->dontSeeInDatabase('carts', ['id' => $guest->id]);
        $this->seeNumRecords(0, 'cart_items', ['cart_id' => $guest->id]);
    }

    public function testMergeWithoutUserCartAdoptsTheGuestCart(): void
    {
        $user  = $this->makeUser();
        $guest = $this->service->create();

        $merged = $this->service->mergeIntoUser((int) $user->id, $guest);

        $this->assertSame($guest->id, $merged?->id);
        $this->assertSame((int) $user->id, $merged->user_id);
    }

    public function testLoginMergesTheCookieCartAndPointsTheCookieAtTheResult(): void
    {
        $user      = $this->makeUser();
        $variantId = $this->makeVariant('A-1', 1000);
        $userCart  = $this->service->create((int) $user->id);
        $this->service->addItem($userCart, $variantId, 1);
        $guest = $this->service->create();
        $this->service->addItem($guest, $variantId, 2);

        $this->withCartCookie($guest->public_id);
        (new CartService())->handleLogin($user);

        $this->seeInDatabase('cart_items', ['cart_id' => $userCart->id, 'variant_id' => $variantId, 'quantity' => 3]);
        $this->dontSeeInDatabase('carts', ['id' => $guest->id]);
        $this->assertSame($userCart->public_id, service('response')->getCookie('cart')?->getValue());
    }

    public function testLoginNeverMergesAnotherUsersCart(): void
    {
        $owner     = $this->makeUser();
        $intruder  = $this->makeUser();
        $variantId = $this->makeVariant('A-1', 1000);
        $ownerCart = $this->service->create((int) $owner->id);
        $this->service->addItem($ownerCart, $variantId, 2);

        $this->withCartCookie($ownerCart->public_id);
        (new CartService())->handleLogin($intruder);

        $this->seeInDatabase('carts', ['id' => $ownerCart->id, 'user_id' => $owner->id]);
        $this->seeNumRecords(1, 'cart_items', ['cart_id' => $ownerCart->id]);
        $this->dontSeeInDatabase('carts', ['user_id' => $intruder->id]);
    }

    public function testLoginEventMergesTheCart(): void
    {
        $user  = $this->makeUser();
        $guest = $this->service->create();
        $this->withCartCookie($guest->public_id);

        Events::trigger('login', $user);

        $this->seeInDatabase('carts', ['id' => $guest->id, 'user_id' => $user->id]);
    }

    public function testPruneDeletesOnlyOldCartsWithoutOrder(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        Time::setTestNow('2026-01-01 10:00:00');
        $old = $this->service->create();
        $this->service->addItem($old, $variantId);
        $ordered = $this->service->create();
        model(CartModel::class, false)->update($ordered->id, ['order_id' => $this->insertOrderRow()]);

        Time::setTestNow('2026-03-15 10:00:00');
        $recent = $this->service->create();

        Time::setTestNow('2026-04-02 10:00:00'); // 91 days after the old ones

        $this->assertSame(1, $this->service->prune());
        $this->dontSeeInDatabase('carts', ['id' => $old->id]);
        $this->seeNumRecords(0, 'cart_items', ['cart_id' => $old->id]);
        $this->seeInDatabase('carts', ['id' => $ordered->id]);
        $this->seeInDatabase('carts', ['id' => $recent->id]);
    }

    public function testChangingItemsKeepsTheCartFromBeingPruned(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        Time::setTestNow('2026-01-01 10:00:00');
        $cart = $this->service->create();

        Time::setTestNow('2026-03-01 10:00:00');
        $this->service->addItem($cart, $variantId);

        Time::setTestNow('2026-04-02 10:00:00');
        $this->assertSame(0, $this->service->prune());
    }

    public function testCalculatorReadsLiveCatalogData(): void
    {
        $standard = $this->makeVariant('A-1', 2490, ['weight_g' => 250]);
        $reduced  = $this->makeVariant('B-1', 1050, [], 'super_reduced');
        $cart     = $this->service->create();
        $this->service->addItem($cart, $standard, 1);
        $this->service->addItem($cart, $reduced, 1);
        $cart = $this->service->setShippingMethod($cart, 'courier');

        $productId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $reduced]);

        $totals = (new CartCalculator(vatMode: new VatMode(true)))->calculate($cart, Locales::second());

        $this->assertSame('Product A-1', $totals->lines[0]->name);
        $this->assertSame(2490 + 1050, $totals->subtotalGross);
        $this->assertSame(250, $totals->summary->weightGrams);
        $this->assertSame(490, $totals->shippingGross);
        $this->assertSame(['23.00', '5.00'], array_map(static fn ($line): string => $line->rate, $totals->vatBreakdown));

        model(ProductModel::class, false)->update($productId, ['status' => 'archived']);

        $totals = (new CartCalculator())->calculate($cart, Locales::default());

        $this->assertSame('Produkt B-1', $totals->unavailableLines[0]->name);
        $this->assertSame(2490, $totals->subtotalGross);
    }

    public function testQuantityTiersSetTheUnitPrice(): void
    {
        $variant = $this->makeVariant('T-1', 96);
        (new PriceTiers())->save($variant, [['min' => 50, 'price' => 90], ['min' => 100, 'price' => 85]]);
        $cart = $this->service->create();
        $this->service->addItem($cart, $variant, 60);

        $line = (new CartCalculator())->calculate($cart, Locales::second())->lines[0];

        $this->assertSame(90, $line->unitPriceGross);
        $this->assertSame(96, $line->basePriceGross);
        $this->assertTrue($line->hasTierPrice());
        $this->assertSame(60 * 90, $line->lineTotalGross);
        $this->assertSame(['min' => 100, 'price' => 85], $line->nextTier);
    }

    public function testLinesCarryTheVariantLabelInTheLocale(): void
    {
        $variantId = $this->makeVariant('M-1', 1000);
        $db        = db_connect();

        $db->table('options')->insert(['code' => 'colour', 'position' => 2]);
        $colour = (int) $db->insertID();
        $db->table('options')->insert(['code' => 'size', 'position' => 1]);
        $size = (int) $db->insertID();

        $db->table('option_values')->insert(['option_id' => $colour, 'code' => 'red', 'position' => 0]);
        $red = (int) $db->insertID();
        $db->table('option_values')->insert(['option_id' => $size, 'code' => 'm', 'position' => 0]);
        $medium = (int) $db->insertID();

        $db->table('option_value_translations')->insertBatch([
            ['option_value_id' => $red, 'locale' => Locales::default(), 'name' => 'Červená'],
            ['option_value_id' => $red, 'locale' => Locales::second(), 'name' => 'Red'],
            ['option_value_id' => $medium, 'locale' => Locales::default(), 'name' => 'M'],
        ]);
        $db->table('variant_option_values')->insertBatch([
            ['variant_id' => $variantId, 'option_value_id' => $red],
            ['variant_id' => $variantId, 'option_value_id' => $medium],
        ]);

        $cart = $this->service->create();
        $this->service->addItem($cart, $variantId);

        $this->assertSame('M / Red', (new CartCalculator())->calculate($cart, Locales::second())->lines[0]->variantLabel);
        $this->assertSame('M / Červená', (new CartCalculator())->calculate($cart, Locales::default())->lines[0]->variantLabel);
    }

    public function testUserIdIsTypedOnTheEntity(): void
    {
        $user = $this->makeUser();
        $cart = $this->service->create((int) $user->id);

        $this->assertSame((int) $user->id, $cart->user_id);
    }
}
