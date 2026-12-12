<?php

declare(strict_types=1);

namespace Tests\Feature\Discounts;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use Tests\Support\Discounts\DiscountFixtures;

/**
 * Applying and removing coupon codes in the cart and at checkout, and the
 * brute-force limit.
 *
 * @internal
 */
final class CouponRoutesTest extends DatabaseTestCase
{
    use CartFixtures;
    use DiscountFixtures;
    use FeatureTestTrait {
        populateGlobals as private populateRequestGlobals;
    }

    /**
     * @var array<string, string>
     */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        cache()->clean();
        helper('money');
    }

    /**
     * @param array<array-key, mixed>|null $params
     */
    protected function populateGlobals(string $name, IncomingRequest $request, ?array $params = null): IncomingRequest
    {
        $request = $this->populateRequestGlobals($name, $request, $params);
        $request->setGlobal('cookie', $this->cookies);

        return $request;
    }

    public function testCartAppliesAndRemovesACouponThroughHtmx(): void
    {
        $this->makeDiscount(['code' => 'TEN'], name: 'Desať percent');
        $cart = $this->openCart(2000);

        $result = $this->withHeaders(['HX-Request' => 'true'])->post('cart/coupon', $this->csrf(['coupon_code' => 'ten']));

        $result->assertOK();
        $result->assertSee('id="cart"');
        $result->assertSee(lang('Cart.coupon.applied'));
        $result->assertSee('Desať percent');
        $result->assertSee('−' . format_money(200));
        $this->seeInDatabase('carts', ['public_id' => $cart, 'coupon_code' => 'TEN']);

        $removed = $this->withHeaders(['HX-Request' => 'true'])->post('cart/coupon/remove', $this->csrf());
        $removed->assertSee(lang('Cart.coupon.removed'));
        $this->seeInDatabase('carts', ['public_id' => $cart, 'coupon_code' => null]);
    }

    public function testAnInvalidCouponShowsAnErrorAndIsNotStored(): void
    {
        $cart = $this->openCart(2000);

        $result = $this->withHeaders(['HX-Request' => 'true'])->post('cart/coupon', $this->csrf(['coupon_code' => 'GUESS']));

        $result->assertOK();
        $result->assertSee(esc(lang('Discounts.errors.invalid')));
        $result->assertSee('aria-invalid="true"');
        $this->seeInDatabase('carts', ['public_id' => $cart, 'coupon_code' => null]);
    }

    public function testCouponAttemptsAreRateLimited(): void
    {
        $this->makeDiscount(['code' => 'REAL']);
        $this->openCart(2000);
        $limit = config(CartConfig::class)->couponAttempts;

        for ($i = 0; $i < $limit; $i++) {
            $this->withHeaders(['HX-Request' => 'true'])->post('cart/coupon', $this->csrf(['coupon_code' => 'GUESS' . $i]))
                ->assertSee(esc(lang('Discounts.errors.invalid')));
        }

        // Even the right code is refused once the attempts are spent.
        $blocked = $this->withHeaders(['HX-Request' => 'true'])->post('cart/coupon', $this->csrf(['coupon_code' => 'REAL']));
        $blocked->assertSee(esc(lang('Cart.coupon.tooManyAttempts')));
        $this->seeInDatabase('carts', ['coupon_code' => null]);

        $checkout = $this->withHeaders(['HX-Request' => 'true'])->post('checkout/coupon', $this->csrf(['coupon_code' => 'REAL']));
        $checkout->assertSee(esc(lang('Cart.coupon.tooManyAttempts')));
    }

    public function testCheckoutSwapsTheCouponBlockAndTheTotalsOutOfBand(): void
    {
        $this->makeDiscount(['code' => 'TEN'], name: 'Desať percent');
        $this->openCart(2000);

        $result = $this->withHeaders(['HX-Request' => 'true'])->post('checkout/coupon', $this->csrf(['coupon_code' => 'TEN']));

        $result->assertOK();
        $result->assertSee('id="checkout-coupon"');
        $result->assertSee('id="checkout-totals" class="mt-4 space-y-2 border-t-2 border-line pt-4 text-sm" hx-swap-oob="true"');
        $this->assertOobOnce((string) $result->response()->getBody());
        $result->assertSee('Desať percent');
        $result->assertSee(esc(lang('Cart.coupon.active', ['TEN'])));

        $page = $this->get('checkout');
        $page->assertOK();
        $page->assertSee('form="checkout-coupon-remove-form"');
        $page->assertSee('id="checkout-coupon-form"');
        // The full page swaps nothing out of band.
        $this->assertStringNotContainsString('hx-swap-oob', (string) $page->response()->getBody());
    }

    public function testAFailedCouponWithoutHtmxShowsTheErrorOnTheOpenFullPage(): void
    {
        $this->openCart(2000);

        $result = $this->post('checkout/coupon', $this->csrf(['coupon_code' => 'GUESS']));
        $result->assertRedirectTo(url_to('checkout'));

        $page = $this->withSession(['errors' => session()->getFlashdata('errors'), '__ci_vars' => ['errors' => 'new']])->get('checkout');
        $page->assertOK();
        $page->assertSee('data-coupon-toggle open');
        $page->assertSee(esc(lang('Cart.coupon.invalid')));
        $this->assertStringNotContainsString('hx-swap-oob', (string) $page->response()->getBody());
    }

    public function testTheCheckoutCouponFieldIsBehindALinkWithoutAnExampleCode(): void
    {
        $this->openCart(2000);

        $body = (string) $this->get('checkout')->response()->getBody();

        $this->assertStringContainsString('data-coupon-toggle>', $body);
        $this->assertStringContainsString(lang('Cart.coupon.have'), $body);
        $input = substr($body, (int) strpos($body, 'id="checkout-coupon-code"'));
        $input = substr($input, 0, (int) strpos($input, '>'));
        $this->assertStringNotContainsString('placeholder=', $input);
    }

    public function testTheCheckoutCouponFieldIsOpenAfterAFailedCode(): void
    {
        $this->openCart(2000);

        $result = $this->withHeaders(['HX-Request' => 'true'])->post('checkout/coupon', $this->csrf(['coupon_code' => 'GUESS']));

        $result->assertSee('data-coupon-toggle open>');
        $result->assertSee(esc(lang('Cart.coupon.invalid')));
    }

    public function testApplyingACouponUpdatesTheTotalOfTheBarOutOfBand(): void
    {
        $this->makeDiscount(['code' => 'TEN'], name: 'Desať percent');
        $this->openCart(2000);

        $result = $this->withHeaders(['HX-Request' => 'true'])->post('checkout/coupon', $this->csrf(['coupon_code' => 'TEN']));

        $result->assertSee('data-checkout-bar-total hx-swap-oob="true">' . esc(format_money(1800)) . '<');
        $this->assertOobOnce((string) $result->response()->getBody());
    }

    /**
     * The summary and the bar each get their totals out of band, once.
     */
    private function assertOobOnce(string $body): void
    {
        foreach (['checkout-totals', 'checkout-bar-totals'] as $id) {
            $this->assertSame(1, substr_count($body, 'id="' . $id . '"'), $id);
            $this->assertSame(1, preg_match('/id="' . $id . '"[^>]*hx-swap-oob="true"/', $body), $id);
        }
    }

    private function openCart(int $price): string
    {
        $service = new CartService();
        $cart    = $service->create();
        $service->addItem($cart, $this->makeVariant('A-1', $price));

        $this->cookies = ['cart' => $cart->public_id];

        return $cart->public_id;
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
}
