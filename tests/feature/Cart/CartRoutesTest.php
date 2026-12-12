<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use Closure;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Cart\Libraries\CartThrottle;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use Tests\Support\Settings\VatModeFixtures;

/**
 * @internal
 */
final class CartRoutesTest extends DatabaseTestCase
{
    use CartFixtures;
    use VatModeFixtures;
    use FeatureTestTrait {
        populateGlobals as private populateRequestGlobals;
    }

    /**
     * Cookies the next requests carry.
     *
     * @var array<string, string>
     */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    protected function tearDown(): void
    {
        $this->forgetVatMode();
        Services::resetSingle('cache');
        Services::resetSingle('throttler');

        parent::tearDown();
    }

    /**
     * FeatureTestTrait has no way to send cookies; add them to each request.
     *
     * @param array<array-key, mixed>|null $params
     */
    protected function populateGlobals(string $name, IncomingRequest $request, ?array $params = null): IncomingRequest
    {
        $request = $this->populateRequestGlobals($name, $request, $params);
        $request->setGlobal('cookie', $this->cookies);

        return $request;
    }

    public function testEmptyCartPage(): void
    {
        $result = $this->get('cart');

        $result->assertOK();
        $result->assertSee(lang('Cart.empty'));
    }

    public function testAddThenCartPageShowsTheLine(): void
    {
        $variantId = $this->makeVariant('A-1', 2490);

        $result = $this->post('cart/items', $this->csrf(['variant_id' => (string) $variantId, 'quantity' => '2']));

        $result->assertRedirectTo(url_to('cart'));
        $cookie = $this->cartCookie($result);
        $this->assertTrue($cookie->isHTTPOnly());
        $this->assertSame('Lax', $cookie->getSameSite());
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $cookie->getValue());

        $this->useCart($cookie->getValue());
        $page = $this->get('cart');

        $page->assertOK();
        $page->assertSee('Produkt A-1');
        $page->assertSee(format_money(4980));
        $this->assertStringNotContainsString('name="cart_id"', (string) $page->response()->getBody());
    }

    public function testAddKeepsAddingToTheSameCart(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $first = $this->post('cart/items', $this->csrf(['variant_id' => (string) $variantId]));
        $this->useCart($this->cartCookie($first)->getValue());
        $this->post('cart/items', $this->csrf(['variant_id' => (string) $variantId, 'quantity' => '3']));

        $this->seeNumRecords(1, 'carts', []);
        $this->seeInDatabase('cart_items', ['variant_id' => $variantId, 'quantity' => 4]);
    }

    public function testAddRefusesInvalidInput(): void
    {
        $draft = $this->makeVariant('D-1', 1000, status: 'draft');

        foreach ([['variant_id' => 'abc'], ['variant_id' => (string) $draft], ['variant_id' => '1', 'quantity' => '500']] as $input) {
            $result = $this->post('cart/items', $this->csrf($input));

            $result->assertRedirect();
            $this->assertIsArray(session()->getFlashdata('errors'));
        }

        $this->seeNumRecords(0, 'cart_items', []);
    }

    public function testAddWithoutCsrfTokenIsRefused(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        try {
            $this->post('cart/items', ['variant_id' => (string) $variantId]);
        } catch (SecurityException) {
            // refused
        }

        $this->seeNumRecords(0, 'cart_items', []);
    }

    public function testChoosingShippingOrPaymentAnnouncesItOutsideTheSwap(): void
    {
        [$cart] = $this->cartWithItem('A-1', 2000);
        $this->useCart($cart);
        $body = static fn ($result): string => (string) $result->response()->getBody();

        // The live region is on the page, outside #cart, and starts empty.
        $page = $this->get('cart');
        $this->assertSame(1, preg_match('/<div id="cart-status"[^>]*aria-live="polite"[^>]*><\/div>/', $body($page)));
        $this->assertStringNotContainsString('id="cart-status" hx-swap-oob', $body($page));

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('cart/shipping', $this->csrf(['shipping_method_code' => 'courier']));
        $this->assertStringContainsString('id="cart-status" hx-swap-oob="innerHTML">' . esc(lang('Cart.announceShipping', [lang('Shipping.seed.courier.name'), format_money(2490)])) . '<', $body($result));
        // The announcement replaces the plain "saved" line.
        $result->assertDontSee(lang('Cart.shippingSet'));

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('cart/payment', $this->csrf(['payment_method_code' => 'cash_on_delivery']));
        $this->assertStringContainsString('id="cart-status" hx-swap-oob="innerHTML">' . esc(lang('Cart.announcePayment', [lang('Payments.seed.cashOnDelivery.name'), format_money(2640)])) . '<', $body($result));

        // Another change clears the region, so no stale total is left behind.
        $result = $this->withHeaders(['HX-Request' => 'true'])->post('cart/clear', $this->csrf());
        $this->assertStringContainsString('id="cart-status" hx-swap-oob="innerHTML"></div>', $body($result));
    }

    public function testAFlashErrorFromTheCheckoutStillShowsOnTheCartPage(): void
    {
        [$cart] = $this->cartWithItem('A-1', 2000);
        $this->useCart($cart);

        $page = $this->withSession(['error' => lang('Checkout.errors.emptyCart'), '__ci_vars' => ['error' => 'new']])->get('cart');

        $page->assertSee(esc(lang('Checkout.errors.emptyCart')));
    }

    public function testHtmxAddAnswersWithAPartial(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('cart/items', $this->csrf(['variant_id' => (string) $variantId]));

        $result->assertOK();
        $result->assertSee(lang('Cart.added'));
        $this->assertStringContainsString('cart-updated', $result->response()->getHeaderLine('HX-Trigger'));
        $this->assertStringNotContainsString('<html', (string) $result->response()->getBody());
        $this->cartCookie($result);
    }

    public function testUpdateAndRemoveOwnItem(): void
    {
        [$cart, $itemId] = $this->cartWithItem();
        $this->useCart($cart);

        $this->post('cart/items/' . $itemId, $this->csrf(['quantity' => '3']))->assertRedirectTo(url_to('cart'));
        $this->seeInDatabase('cart_items', ['id' => $itemId, 'quantity' => 3]);

        $this->post('cart/items/' . $itemId . '/remove', $this->csrf())->assertRedirectTo(url_to('cart'));
        $this->dontSeeInDatabase('cart_items', ['id' => $itemId]);
    }

    public function testClearEmptiesOnlyTheOwnCart(): void
    {
        [$cart, $itemId] = $this->cartWithItem();
        [, $theirItem]   = $this->cartWithItem('B-1');
        $this->useCart($cart);

        $page = $this->get('cart');
        $page->assertSee(lang('Cart.clear'));
        $this->assertStringContainsString('action="' . url_to('cart-clear') . '"', (string) $page->response()->getBody());

        $result = $this->withHeaders(['HX-Request' => 'true'])->post('cart/clear', $this->csrf());

        $result->assertOK();
        $result->assertSee(lang('Cart.cleared'));
        $result->assertSee(lang('Cart.empty'));
        $this->dontSeeInDatabase('cart_items', ['id' => $itemId]);
        $this->seeInDatabase('cart_items', ['id' => $theirItem]);
    }

    public function testCartLinesShowAQuantityStepper(): void
    {
        [$cart, $itemId] = $this->cartWithItem();
        $this->useCart($cart);

        $body = (string) $this->get('cart')->response()->getBody();

        // − is disabled at 1, + posts the next quantity
        $this->assertMatchesRegularExpression('#name="quantity" value="1">\s*<button type="submit"[^>]*disabled>−</button>#', $body);
        $this->assertMatchesRegularExpression('#name="quantity" value="2">\s*<button type="submit"[^>]*>\+</button>#', $body);
        $this->assertStringContainsString('action="' . url_to('cart-update', $itemId) . '"', $body);
    }

    public function testHtmxUpdateAnswersWithTheCartPartial(): void
    {
        [$cart, $itemId] = $this->cartWithItem();
        $this->useCart($cart);

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('cart/items/' . $itemId, $this->csrf(['quantity' => '5']));

        $result->assertOK();
        $result->assertSee('id="cart"');
        $result->assertSee(lang('Cart.updated'));
        $this->assertStringNotContainsString('<html', (string) $result->response()->getBody());
        $this->seeInDatabase('cart_items', ['id' => $itemId, 'quantity' => 5]);
    }

    public function testCannotModifyAnotherCartsItem(): void
    {
        [, $theirItem] = $this->cartWithItem();
        [$mine]        = $this->cartWithItem('B-1');
        $this->useCart($mine);

        $this->assertNotFound(fn () => $this->post('cart/items/' . $theirItem, $this->csrf(['quantity' => '9'])));
        $this->assertNotFound(fn () => $this->post('cart/items/' . $theirItem . '/remove', $this->csrf()));

        $this->seeInDatabase('cart_items', ['id' => $theirItem, 'quantity' => 1]);
    }

    public function testWithoutACartItemRoutesAreNotFound(): void
    {
        [, $itemId] = $this->cartWithItem();

        $this->assertNotFound(fn () => $this->post('cart/items/' . $itemId, $this->csrf(['quantity' => '2'])));
        $this->seeInDatabase('cart_items', ['id' => $itemId, 'quantity' => 1]);
    }

    public function testTheCartControlsHaveIdsSoTheFocusSurvivesASwap(): void
    {
        [$cart, $itemId] = $this->cartWithItem();
        $this->useCart($cart);

        $body = (string) $this->get('cart')->response()->getBody();

        // htmx puts the focus back only on an element with an id
        $this->assertStringContainsString('id="cart-shipping-courier" name="shipping_method_code"', $body);
        $this->assertStringContainsString('id="cart-payment-cash_on_delivery" name="payment_method_code"', $body);
        $this->assertStringContainsString('id="qty-inc-' . $itemId . '"', $body);
        $this->assertStringContainsString('id="qty-dec-' . $itemId . '"', $body);
    }

    public function testTheCartSwapKeepsTheScrollPositionAndThePlainPostLandsOnTheChoice(): void
    {
        [$cart] = $this->cartWithItem();
        $this->useCart($cart);

        $body = (string) $this->get('cart')->response()->getBody();

        // Every swap of #cart leaves the scroll position alone, also when the focus returns to the radio
        $this->assertStringContainsString('hx-swap="outerHTML show:none focus-scroll:false"', $body);
        $this->assertSame(0, preg_match('/hx-swap="outerHTML"/', $body));
        // The anchors a plain POST redirects to
        $this->assertStringContainsString('<form id="cart-shipping-choice" action=', $body);
        $this->assertStringContainsString('<form id="cart-payment-choice" action=', $body);
    }

    public function testAPlainPostKeepsTheChoiceInViewInTheVisitorsLanguage(): void
    {
        setting('Languages.enabled', [Locales::second()]);
        [$cart] = $this->cartWithItem('A-1', 2000);
        $this->useCart($cart);

        $this->post(Locales::second() . '/cart/shipping', $this->csrf(['shipping_method_code' => 'courier']))
            ->assertRedirectTo(url_to(Locales::second() . ':cart') . '#cart-shipping-choice');
    }

    public function testAPlainPostThatReplacesThePaymentRedirectsToTheTopWhereTheMessageIs(): void
    {
        [$cart] = $this->cartWithItem('A-1', 2000);
        $this->useCart($cart);
        $this->post('cart/shipping', $this->csrf(['shipping_method_code' => 'courier']));
        $this->post('cart/payment', $this->csrf(['payment_method_code' => 'cash_on_delivery']));

        // Pickup leaves bank transfer only: it replaces the cash on delivery, and says so
        $this->post('cart/shipping', $this->csrf(['shipping_method_code' => 'pickup']))->assertRedirectTo(url_to('cart'));
        $this->assertSame(
            lang('Cart.paymentReplaced', [(string) (new PaymentService())->find('bank_transfer')?->name]),
            session()->getFlashdata('message'),
        );
    }

    public function testAPlainPostThatClearsThePaymentRedirectsToTheTopWhereTheMessageIs(): void
    {
        [$cart] = $this->cartWithItem('A-1', 2000);
        $this->useCart($cart);
        $this->post('cart/shipping', $this->csrf(['shipping_method_code' => 'courier']));
        $this->post('cart/payment', $this->csrf(['payment_method_code' => 'cash_on_delivery']));
        // Nothing is left that goes with pickup
        $this->db->table('payment_methods')->where('code', 'bank_transfer')->update(['is_active' => 0]);

        $this->post('cart/shipping', $this->csrf(['shipping_method_code' => 'pickup']))->assertRedirectTo(url_to('cart'));
        $this->assertSame(lang('Cart.paymentCleared'), session()->getFlashdata('message'));
    }

    public function testShippingAndPaymentAreSavedAndShownInTotals(): void
    {
        [$cart] = $this->cartWithItem('A-1', 2000);
        $this->useCart($cart);

        $this->post('cart/shipping', $this->csrf(['shipping_method_code' => 'courier']))->assertRedirectTo(url_to('cart') . '#cart-shipping-choice');
        $this->post('cart/payment', $this->csrf(['payment_method_code' => 'cash_on_delivery']))->assertRedirectTo(url_to('cart') . '#cart-payment-choice');

        $this->seeInDatabase('carts', ['public_id' => $cart, 'shipping_method_code' => 'courier', 'payment_method_code' => 'cash_on_delivery']);

        $page = $this->get('cart');
        $page->assertSee(format_money(2640)); // 20.00 + 4.90 shipping + 1.50 fee

        $this->post('cart/shipping', $this->csrf(['shipping_method_code' => 'teleport']));
        $this->seeInDatabase('carts', ['public_id' => $cart, 'shipping_method_code' => 'courier']);
    }

    public function testPaymentOptionsFollowTheChosenShipping(): void
    {
        [$cart] = $this->cartWithItem('A-1', 2000);
        $this->useCart($cart);

        // Nothing chosen yet: every payment method is offered.
        $page = $this->get('cart');
        $page->assertSee('value="cash_on_delivery"');
        $page->assertSee('value="bank_transfer"');

        $this->post('cart/shipping', $this->csrf(['shipping_method_code' => 'pickup']));
        $page = $this->get('cart');

        $page->assertSee('value="bank_transfer"');
        $page->assertDontSee('value="cash_on_delivery"');
    }

    public function testChoosingPickupClearsCashOnDeliveryWithAMessage(): void
    {
        [$cart] = $this->cartWithItem('A-1', 2000);
        $this->useCart($cart);
        $this->post('cart/shipping', $this->csrf(['shipping_method_code' => 'courier']));
        $this->post('cart/payment', $this->csrf(['payment_method_code' => 'cash_on_delivery']));

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('cart/shipping', $this->csrf(['shipping_method_code' => 'pickup']));

        $result->assertOK();
        $result->assertSee(lang('Cart.paymentReplaced', [(string) (new PaymentService())->find('bank_transfer')?->name]));
        $result->assertDontSee('value="cash_on_delivery"');
        // Pickup leaves bank transfer as the only payment method, so it is chosen.
        $this->seeInDatabase('carts', ['public_id' => $cart, 'shipping_method_code' => 'pickup', 'payment_method_code' => 'bank_transfer']);
    }

    public function testAPaymentNotAllowedWithTheShippingIsRefused(): void
    {
        [$cart] = $this->cartWithItem('A-1', 2000);
        $this->useCart($cart);
        $this->post('cart/shipping', $this->csrf(['shipping_method_code' => 'pickup']));

        $this->post('cart/payment', $this->csrf(['payment_method_code' => 'cash_on_delivery']))->assertRedirectTo(url_to('cart'));

        $this->assertSame(['payment_method_code' => lang('Cart.errors.paymentMethod')], session()->getFlashdata('errors'));
        $this->seeInDatabase('carts', ['public_id' => $cart, 'payment_method_code' => null]);
    }

    public function testFreeShippingProgressFollowsTheCart(): void
    {
        helper('money');
        [$cart, $itemId] = $this->cartWithItem('A-1', 4760);
        $this->useCart($cart);

        $page = $this->get('cart');
        $page->assertSee('data-free-shipping');
        $page->assertSee(esc(lang('Cart.freeShippingRemaining', [format_money(1240)])));

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('cart/items/' . $itemId, $this->csrf(['quantity' => '2']));

        $result->assertSee(esc(lang('Cart.freeShippingReached')));
        $result->assertDontSee(esc(lang('Cart.freeShippingRemaining', [format_money(1240)])));
    }

    public function testNoFreeShippingProgressWithoutAThreshold(): void
    {
        $this->db->table('shipping_methods')->update(['free_from_gross' => null]);
        [$cart] = $this->cartWithItem('A-1', 1000);
        $this->useCart($cart);

        $this->get('cart')->assertDontSee('data-free-shipping');
    }

    public function testAVatPayerCartShowsTheVatAndItsBreakdown(): void
    {
        $this->sellerIsVatPayer();
        [$cart] = $this->cartWithItem('A-1', 2460);
        $this->useCart($cart);

        $page = $this->get('cart');

        $page->assertOK();
        $page->assertSee(lang('Cart.vatIncluded'));
        $page->assertSee(lang('Cart.vatBreakdown'));
        $page->assertSee(format_money(460)); // 23 % of 24.60
        $page->assertSee(format_money(2460));
    }

    public function testANonVatPayerCartShowsNoVat(): void
    {
        $this->sellerIsVatPayer(false);
        [$cart] = $this->cartWithItem('A-1', 2460);
        $this->useCart($cart);

        $page = $this->get('cart');

        $page->assertOK();
        $page->assertSee(format_money(2460));
        $page->assertDontSee(lang('Cart.vatIncluded'));
        $page->assertDontSee(lang('Cart.vatBreakdown'));
        $page->assertDontSee('data-vat-breakdown');
    }

    public function testCartChangesAreRateLimited(): void
    {
        $this->freshRateLimit(2);
        [$cart, $itemId] = $this->cartWithItem();
        $this->useCart($cart);

        $this->post('cart/items/' . $itemId, $this->csrf(['quantity' => '2']))->assertRedirectTo(url_to('cart'));
        $this->withHeaders(['HX-Request' => 'true'])->post('cart/items/' . $itemId, $this->csrf(['quantity' => '3']))->assertOK();

        // Plain (or boosted) form: the cart page with the message
        $page = $this->withHeaders([])->post('cart/items/' . $itemId, $this->csrf(['quantity' => '4']));
        $page->assertStatus(429);
        $page->assertSee(lang('Cart.tooManyChanges'));
        $this->assertStringContainsString('<html', (string) $page->response()->getBody());
        $this->assertSame('60', $page->response()->getHeaderLine('Retry-After'));
        $this->assertSame('true', $page->response()->getHeaderLine('X-Swap-Error'));
        $this->seeInDatabase('cart_items', ['id' => $itemId, 'quantity' => 3]);

        // htmx: the cart partial
        $partial = $this->withHeaders(['HX-Request' => 'true'])->post('cart/items/' . $itemId . '/remove', $this->csrf());
        $partial->assertStatus(429);
        $partial->assertSee('id="cart"');
        $partial->assertSee(lang('Cart.tooManyChanges'));
        $this->assertStringNotContainsString('<html', (string) $partial->response()->getBody());
        $this->seeInDatabase('cart_items', ['id' => $itemId]);

        // htmx add from a product page: the add result partial
        $added = $this->withHeaders(['HX-Request' => 'true'])->post('cart/items', $this->csrf(['variant_id' => (string) $this->makeVariant('B-1', 500)]));
        $added->assertStatus(429);
        $added->assertSee('id="cart-add-result"');
        $added->assertSee(lang('Cart.tooManyChanges'));
        $this->dontSeeInDatabase('cart_items', ['quantity' => 1, 'id !=' => $itemId]);
    }

    public function testTheCartRateLimitCountsPerSessionToo(): void
    {
        $this->freshRateLimit(1);

        $this->assertTrue(CartThrottle::allow('192.0.2.10', 'session-a'));
        // Another address, the same session
        $this->assertFalse(CartThrottle::allow('192.0.2.11', 'session-a'));
        // Another session, the same address
        $this->assertFalse(CartThrottle::allow('192.0.2.10', 'session-b'));
        $this->assertTrue(CartThrottle::allow('192.0.2.12', 'session-c'));
    }

    /**
     * A cart with one item; returns its public id and the item id.
     *
     * @return array{string, int}
     */
    private function cartWithItem(string $sku = 'A-1', int $price = 1000): array
    {
        $service = new CartService();
        $cart    = $service->create();
        $item    = $service->addItem($cart, $this->makeVariant($sku, $price));

        return [$cart->public_id, $item->id];
    }

    /**
     * @param array<string, string> $data
     *
     * @return array<string, string>
     */
    private function csrf(array $data = []): array
    {
        return $data + [csrf_token() => csrf_hash()];
    }

    private function freshRateLimit(int $changes): void
    {
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');
        config(CartConfig::class)->itemChanges = $changes;
    }

    private function useCart(?string $publicId): void
    {
        $this->cookies = $publicId === null ? [] : ['cart' => $publicId];
    }

    /**
     * In tests the framework lets PageNotFoundException through instead of
     * rendering the 404 page.
     *
     * @param Closure(): TestResponse $request
     */
    private function assertNotFound(Closure $request): void
    {
        try {
            $request()->assertStatus(404);
        } catch (PageNotFoundException) {
            // the 404 page
        }
    }

    private function cartCookie(TestResponse $result): Cookie
    {
        $cookie = $result->response()->getCookie('cart');
        $this->assertInstanceOf(Cookie::class, $cookie);

        return $cookie;
    }
}
