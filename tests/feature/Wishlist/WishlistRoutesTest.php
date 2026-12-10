<?php

declare(strict_types=1);

namespace Tests\Feature\Wishlist;

use CodeIgniter\Config\Services;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;
use IgniterShop\Wishlist\Libraries\WishlistThrottle;
use IgniterShop\Wishlist\Services\WishlistService;
use Michalsn\CodeIgniterSignedUrl\Config\Services as SignedUrlServices;
use Tests\Support\Account\AccountFixtures;
use Tests\Support\Wishlist\WishlistFixtures;

/**
 * @internal
 */
final class WishlistRoutesTest extends DatabaseTestCase
{
    use AccountFixtures;
    use AuthenticationTesting;
    use CartFixtures;
    use SignsUrls;
    use WishlistFixtures;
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
        auth()->logout();
        WishlistService::clearCache();
    }

    protected function tearDown(): void
    {
        auth()->logout();
        Services::resetSingle('cache');
        Services::resetSingle('throttler');
        service('settings')->forget('Wishlist.guestsEnabled');
        WishlistService::clearCache();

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

    public function testAPlainPostSavesAndRedirectsBackWithTheCookie(): void
    {
        $productId = $this->makeProduct('W-1');

        $result = $this->post('wishlist/toggle', $this->csrf(['product_id' => (string) $productId]));

        $result->assertRedirect();
        $this->assertSame(lang('Wishlist.saved'), session()->getFlashdata('message'));
        $cookie = $result->response()->getCookie('wishlist');
        $this->assertInstanceOf(Cookie::class, $cookie);
        $this->assertTrue($cookie->isHTTPOnly());
        $this->seeInDatabase('wishlists', ['public_id' => $cookie->getValue(), 'user_id' => null]);
        $this->seeInDatabase('wishlist_items', ['product_id' => $productId]);
    }

    public function testHtmxGetsThePressedButtonAndTheCountUpdates(): void
    {
        $productId = $this->makeProduct('W-1');

        $result = $this->withHeaders(['HX-Request' => 'true'])->post('wishlist/toggle', $this->csrf(['product_id' => (string) $productId, 'context' => 'page']));

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('aria-pressed="true"', $body);
        $this->assertStringContainsString(esc(lang('Wishlist.button.removeNamed', ['Produkt W-1']), 'attr'), $body);
        $this->assertStringContainsString('hx-swap-oob', $body);
        $this->assertStringNotContainsString('<html', $body);
        $this->assertStringContainsString('wishlist-updated', $result->response()->getHeaderLine('HX-Trigger'));

        $this->useList($result->response()->getCookie('wishlist')?->getValue());
        $this->assertSame('1', (string) $this->get('wishlist/count')->response()->getBody());

        $removed = $this->withHeaders(['HX-Request' => 'true'])->post('wishlist/toggle', $this->csrf(['product_id' => (string) $productId]));
        $this->assertStringContainsString('aria-pressed="false"', (string) $removed->response()->getBody());
        $this->dontSeeInDatabase('wishlist_items', ['product_id' => $productId]);
    }

    public function testTheToggleNeedsACsrfToken(): void
    {
        $productId = $this->makeProduct('W-1');

        try {
            $this->post('wishlist/toggle', ['product_id' => (string) $productId]);
        } catch (SecurityException) {
            // refused
        }

        $this->seeNumRecords(0, 'wishlist_items', []);
    }

    public function testAnUnavailableProductIsRefusedWithAMessage(): void
    {
        $draft = $this->makeProduct('W-D', status: 'draft');

        $result = $this->withHeaders(['HX-Request' => 'true'])->post('wishlist/toggle', $this->csrf(['product_id' => (string) $draft]));

        $result->assertSee(lang('Wishlist.errors.productUnavailable'));
        $result->assertSee('data-wishlist-error');
        $this->seeNumRecords(0, 'wishlist_items', []);
    }

    public function testChangesAreRateLimited(): void
    {
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');
        config(WishlistConfig::class)->changes = 1;

        try {
            $productId = $this->makeProduct('W-1');
            $this->withHeaders(['HX-Request' => 'true'])->post('wishlist/toggle', $this->csrf(['product_id' => (string) $productId]))->assertOK();

            $result = $this->withHeaders(['HX-Request' => 'true'])->post('wishlist/toggle', $this->csrf(['product_id' => (string) $this->makeProduct('W-2')]));

            $result->assertStatus(429);
            $result->assertSee(lang('Wishlist.errors.tooMany'));
            $this->assertSame('true', $result->response()->getHeaderLine('X-Swap-Error'));
            $this->seeNumRecords(1, 'wishlist_items', []);
        } finally {
            config(WishlistConfig::class)->changes = 30;
        }
    }

    public function testTheRateLimitCountsPerSessionToo(): void
    {
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');
        config(WishlistConfig::class)->changes = 1;

        try {
            $this->assertTrue(WishlistThrottle::allow('192.0.2.10', 'session-a'));
            $this->assertFalse(WishlistThrottle::allow('192.0.2.11', 'session-a'));
            $this->assertFalse(WishlistThrottle::allow('192.0.2.10', 'session-b'));
            $this->assertTrue(WishlistThrottle::allow('192.0.2.12', 'session-c'));
        } finally {
            config(WishlistConfig::class)->changes = 30;
        }
    }

    public function testTheWishlistPageListsTheSavedProducts(): void
    {
        $saved = $this->listWith(null, [$this->makeProduct('W-1')]);
        $this->makeProduct('W-2');
        $this->useList($saved->public_id);

        $result = $this->get('wishlist');

        $result->assertOK();
        $result->assertSee('Produkt W-1');
        $result->assertDontSee('Produkt W-2');
        $result->assertSee('data-wishlist-item');
        $result->assertSee(lang('Wishlist.page.guestNote'));
        $this->assertSame('noindex', $result->response()->getHeaderLine('X-Robots-Tag'));
    }

    public function testAnEmptyWishlist(): void
    {
        $this->get('wishlist')->assertSee(lang('Wishlist.page.empty'));
    }

    public function testRemovingOnTheWishlistPage(): void
    {
        $productId = $this->makeProduct('W-1');
        $this->useList($this->listWith(null, [$productId])->public_id);

        $result = $this->withHeaders(['HX-Request' => 'true'])->post('wishlist/toggle', $this->csrf(['product_id' => (string) $productId, 'context' => 'list']));

        $result->assertSee('data-wishlist-removed');
        $this->dontSeeInDatabase('wishlist_items', ['product_id' => $productId]);
    }

    public function testProductCardsAndThePageShowTheHeart(): void
    {
        $productId = $this->makeProduct('W-1');
        $slug      = (string) $this->grabFromDatabase('product_translations', 'slug', ['product_id' => $productId, 'locale' => Locales::default()]);
        $this->useList($this->listWith(null, [$productId])->public_id);

        $page = $this->get('p/' . $slug);

        $page->assertOK();
        $page->assertSee('data-wishlist-toggle');
        $page->assertSee('aria-pressed="true"');
        $page->assertSee('data-wishlist-link');

        $home = $this->get('/');
        $this->assertStringContainsString(esc(lang('Wishlist.button.removeNamed', ['Produkt W-1']), 'attr'), (string) $home->response()->getBody());
    }

    public function testGuestsAreAskedToSignInWhenSwitchedOff(): void
    {
        service('settings')->set('Wishlist.guestsEnabled', false);
        $productId = $this->makeProduct('W-1');

        $result = $this->post('wishlist/toggle', $this->csrf(['product_id' => (string) $productId]));

        $result->assertRedirectTo(url_to('login'));
        $this->seeNumRecords(0, 'wishlists', []);
        $this->get('wishlist')->assertSee(lang('Wishlist.page.signIn'));
    }

    public function testASignedInCustomerSavesToTheAccountAndSeesTheAccountLink(): void
    {
        $user = $this->makeCustomerUser();
        $user->addGroup('customer');
        $productId = $this->makeProduct('W-1');

        $this->actingAs($user)->post('wishlist/toggle', $this->csrf(['product_id' => (string) $productId]))->assertRedirect();

        $this->seeInDatabase('wishlists', ['user_id' => $user->id]);
        // No guest list on the side
        $this->seeNumRecords(1, 'wishlists', []);

        $account = $this->actingAs($user)->get('account');
        $account->assertOK();
        $account->assertSeeLink(lang('Wishlist.page.title'));
    }

    public function testASignedInCustomerSeesTheListInTheAccount(): void
    {
        $user = $this->makeCustomerUser();
        $user->addGroup('customer');
        $productId = $this->makeProduct('W-1');
        $slug      = (string) $this->grabFromDatabase('product_translations', 'slug', ['product_id' => $productId, 'locale' => Locales::default()]);
        $this->actingAs($user)->post('wishlist/toggle', $this->csrf(['product_id' => (string) $productId]));

        // The storefront URL hands a signed-in customer over to the account
        $this->actingAs($user)->get('wishlist')->assertRedirectTo(url_to('account-wishlist'));

        $result = $this->actingAs($user)->get('account/wishlist');

        $result->assertOK();
        $result->assertSee('Produkt W-1');
        $result->assertSee('data-wishlist-item');
        $this->assertStringContainsString(esc(url_to('shop-product', $slug), 'attr'), (string) $result->response()->getBody());
        // The account navigation, with the wishlist link as the current page
        $result->assertSee(lang('Account.nav.orders'));
        $this->assertMatchesRegularExpression('#<a href="' . preg_quote(esc(url_to('account-wishlist'), 'attr'), '#') . '"[^>]*aria-current="page"#', (string) $result->response()->getBody());
        $result->assertDontSee(lang('Wishlist.page.guestNote'));
        $this->assertSame('noindex, nofollow', $result->response()->getHeaderLine('X-Robots-Tag'));
    }

    public function testTheStorefrontListSendsASignedInCustomerToTheirOwnLanguage(): void
    {
        $user = $this->makeCustomerUser();
        $user->addGroup('customer');
        $second = Locales::second();
        service('request')->setLocale($second);

        $result = $this->actingAs($user)->get($second . '/wishlist');

        $result->assertRedirect();
        $this->assertStringContainsString('/' . $second . '/account/wishlist', (string) $result->getRedirectUrl());
    }

    public function testAnEmptyAccountWishlistAndGuestsSignIn(): void
    {
        $user = $this->makeCustomerUser();
        $user->addGroup('customer');

        $this->actingAs($user)->get('account/wishlist')->assertSee(lang('Wishlist.page.empty'));

        auth()->logout();
        $this->get('account/wishlist')->assertRedirectTo(url_to('login'));
    }

    public function testTheUnsubscribeLinkWithdrawsConsent(): void
    {
        $this->useSigningKey();

        try {
            $customerId = $this->customerOf($this->makeUser(), true);
            $url        = $this->relativeUrl(SignedUrlServices::signedurl()->urlTo('wishlist-unsubscribe', $customerId));

            $this->get($url)->assertSee(lang('Wishlist.unsubscribe.confirm'));
            // One-click from a mail client: no CSRF token
            $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertSee(lang('Wishlist.unsubscribe.done'));

            $this->assertFalse(model(CustomerModel::class, false)->find($customerId)->hasMarketingConsent());
        } finally {
            $this->restoreSigningKey();
        }
    }

    public function testAnUnsignedUnsubscribeIsNotFound(): void
    {
        $customerId = $this->customerOf($this->makeUser(), true);

        $this->assertNotFound(fn (): TestResponse => $this->get('wishlist/unsubscribe/' . $customerId));
        $this->assertNotFound(fn (): TestResponse => $this->post('wishlist/unsubscribe/' . $customerId . '?signature=forged'));

        $this->assertTrue(model(CustomerModel::class, false)->find($customerId)->hasMarketingConsent());
    }

    /**
     * @param callable(): TestResponse $request
     */
    private function assertNotFound(callable $request): void
    {
        try {
            $request()->assertStatus(404);
        } catch (PageNotFoundException) {
            // the 404 page
        }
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

    private function useList(?string $publicId): void
    {
        $this->cookies = $publicId === null ? [] : ['wishlist' => $publicId];
    }
}
