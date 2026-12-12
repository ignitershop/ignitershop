<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;

/**
 * The shop layout renders the header on every storefront page,
 * including pages from other domains (cart, sign-in).
 *
 * @internal
 */
final class HeaderTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;

    public function testGuestSeesSignInAndAnEmptyCart(): void
    {
        $result = $this->get('/');

        $result->assertOK();
        $result->assertSee(lang('Shop.nav.login'));
        $this->assertMatchesRegularExpression('#id="cart-count"[^>]*>0</span>#', (string) $result->getBody());
        $result->assertDontSee(lang('Shop.nav.logout'));
        $result->assertDontSee(lang('Shop.nav.myAccount'));
    }

    public function testSignedInUserSeesEmailAndSignOut(): void
    {
        $user   = $this->makeUser();
        $result = $this->actingAs($user)->get('/');

        $result->assertSee((string) ($user->email ?? $user->username));
        $result->assertSee(lang('Shop.nav.logout'));
        $result->assertSee(lang('Shop.nav.myAccount'));
        $this->assertStringContainsString('href="' . esc(url_to('account')) . '"', (string) $result->response()->getBody());
        $result->assertDontSee(lang('Shop.nav.admin'));
    }

    public function testHeaderCountsItemsInTheCurrentCart(): void
    {
        $this->seedShop();
        $service = new CartService();
        $cart    = $service->create();
        $service->addItem($cart, $this->makeVariant('HDR-1', 1000), 3);
        $service->addItem($cart, $this->makeVariant('HDR-2', 500), 2);

        $this->withCartCookie($cart->public_id);

        $this->assertMatchesRegularExpression('#id="cart-count"[^>]*>5</span>#', (string) $this->get('/')->getBody());

        // The badge reloads this after every cart change (cart-updated)
        $this->assertSame('5', (string) $this->get('cart/count')->response()->getBody());
    }

    public function testCartAndSignInPagesHaveTheHeader(): void
    {
        $this->get('cart')->assertSee(lang('Shop.nav.cart'));
        $this->get('login')->assertSee(lang('Shop.nav.cart'));
    }

    public function testTheShopNameAndLogoComeFromTheConfig(): void
    {
        $config       = config(Shop::class);
        $config->name = 'Test Workshop';

        $body = (string) $this->get('/')->getBody();
        $this->assertStringContainsString('Test Workshop', $body);
        $this->assertStringNotContainsString('<img src="' . base_url('assets/brand/logo.svg'), $body);

        $config->logo = 'assets/brand/logo.svg';

        $this->assertStringContainsString(
            '<img src="' . base_url('assets/brand/logo.svg') . '" alt="Test Workshop"',
            (string) $this->get('/')->getBody(),
        );
    }

    public function testAnSvgLogoKeepsItsOwnProportions(): void
    {
        // getimagesize() cannot read an SVG: the size comes from its viewBox
        $file = 'media/test-logo-' . bin2hex(random_bytes(4)) . '.svg';
        file_put_contents(FCPATH . $file, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 930 539" width="930" height="539"><rect width="930" height="539"/></svg>');

        try {
            config(Shop::class)->logo = $file;

            $this->assertMatchesRegularExpression('#<img src="' . preg_quote(base_url($file), '#') . '"[^>]*width="930" height="539"#', (string) $this->get('/')->getBody());
        } finally {
            unlink(FCPATH . $file);
        }
    }

    public function testEveryPageHasASkipLinkToTheContent(): void
    {
        $body = (string) $this->get('/')->getBody();

        $this->assertStringContainsString('<a href="#content" class="skip-link">', $body);
        $this->assertStringContainsString('<div id="content"', $body);
    }

    public function testThePhoneMenuButtonCarriesTheWordAndTheHeaderItsState(): void
    {
        $body = (string) $this->get('/')->getBody();

        $this->assertMatchesRegularExpression('#<button[^>]*data-menu-button[^>]*>.*?<span>\s*' . preg_quote(lang('Shop.nav.menu'), '#') . '\s*</span>\s*</button>#s', $body);
        // The header's state is what storefront.css and shop-ui.js agree on
        $this->assertStringContainsString('data-menu-button-state=', $body);
        $this->assertStringContainsString('id="site-menu"', $body);
    }

    public function testTheCheckoutHasNoMenuButtonAndTheCartKeepsIt(): void
    {
        $this->seedShop();
        $service = new CartService();
        $cart    = $service->create();
        $service->addItem($cart, $this->makeVariant('HDR-3', 1000), 1);
        $this->withCartCookie($cart->public_id);

        $checkout = $this->get('checkout');
        $checkout->assertOK();
        $this->assertStringNotContainsString('<button type="button" data-menu-button', (string) $checkout->getBody());
        $this->assertStringNotContainsString('id="site-menu"', (string) $checkout->getBody());

        $this->assertStringContainsString('<button type="button" data-menu-button', (string) $this->get('cart')->getBody());

        // The same in the other language, under its URL prefix
        $prefixed = $this->get(Locales::second() . '/checkout');
        $prefixed->assertOK();
        $this->assertStringNotContainsString('<button type="button" data-menu-button', (string) $prefixed->getBody());
    }

    public function testThePhoneCheckoutBarHasBackToTheCartAndTheSellersPhone(): void
    {
        $this->seedShop();
        $service = new CartService();
        $cart    = $service->create();
        $service->addItem($cart, $this->makeVariant('HDR-4', 1000), 1);
        $this->withCartCookie($cart->public_id);
        (new SellerSettings())->save(['phone' => '+421 900 123 456', 'email' => 'help@example.test']);

        $body = (string) $this->get('checkout')->getBody();
        $this->assertMatchesRegularExpression('#<a href="' . preg_quote(url_to('cart'), '#') . '"[^>]*lg:hidden"[^>]*>.*?<span class="sr-only">' . preg_quote(lang('Shop.nav.back'), '#') . '</span>' . preg_quote(lang('Shop.nav.cart'), '#') . '#s', $body);
        $this->assertMatchesRegularExpression('#<a href="tel:\+421900123456"[^>]*lg:hidden#', $body);
        // The cart link and the search of the phone bar make room for them; large screens keep the cart link
        $this->assertMatchesRegularExpression('#<a href="' . preg_quote(url_to('cart'), '#') . '" class="hidden lg:inline-flex#', $body);

        // Without a phone the e-mail address is the help contact
        (new SellerSettings())->save(['phone' => '', 'email' => 'help@example.test']);
        $this->assertStringContainsString('<a href="mailto:help@example.test"', (string) $this->get('checkout')->getBody());

        // Without either there is no help link
        (new SellerSettings())->save(['phone' => '', 'email' => '']);
        $body = (string) $this->get('checkout')->getBody();
        $this->assertStringNotContainsString('href="tel:', $body);
        $this->assertStringNotContainsString('href="mailto:', $body);
    }

    public function testOtherPagesKeepTheFullPhoneBar(): void
    {
        $body = (string) $this->get('cart')->getBody();

        $this->assertStringNotContainsString('<span class="sr-only">' . lang('Shop.nav.back') . '</span>', $body);
        $this->assertStringNotContainsString('href="tel:', $body);
        $this->assertMatchesRegularExpression('#<a href="' . preg_quote(url_to('cart'), '#') . '" class="inline-flex shrink-0#', $body);
    }
}
