<?php

declare(strict_types=1);

namespace Tests\Feature\Wishlist;

use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Wishlist\Config\Wishlist;
use IgniterShop\Wishlist\Services\WishlistOffers;
use Tests\Support\Wishlist\WishlistFixtures;

/**
 * @internal
 */
final class AdminWishlistTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use SignsUrls;
    use WishlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->useSigningKey();
    }

    protected function tearDown(): void
    {
        $this->restoreSigningKey();
        service('settings')->forget('Wishlist.guestsEnabled');
        service('settings')->forget('Wishlist.maxItems');

        parent::tearDown();
    }

    public function testCustomersAreDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/wishlist');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testStaffWithoutThePermissionAreDenied(): void
    {
        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $this->actingAs($user)->get('admin/wishlist')->assertRedirect();
        $this->actingAs($user)->get('admin/wishlist/products/1/offer')->assertRedirect();
    }

    public function testTheSettingsNeedTheSettingsPermission(): void
    {
        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access', 'wishlist.manage');

        $this->actingAs($user)->get('admin/wishlist')->assertOK();
        $this->actingAs($user)->get('admin/wishlist/settings')->assertRedirect();
        $this->postAs($user, 'admin/wishlist/settings', ['maxItems' => '7'])->assertRedirect();
        $this->assertNotSame(7, (int) service('settings')->get('Wishlist.maxItems'));
    }

    public function testEveryAdminRouteOfTheModuleNeedsAPermission(): void
    {
        $routes = service('routes');
        $routes->loadRoutes();

        $checked = 0;

        foreach (['GET', 'POST'] as $verb) {
            foreach (array_keys($routes->getRoutes($verb)) as $route) {
                if (! str_starts_with((string) $route, 'admin/wishlist')) {
                    continue;
                }

                $filters = $routes->getFiltersForRoute((string) $route, $verb);
                $this->assertNotSame([], array_filter($filters, static fn (string $filter): bool => str_starts_with($filter, 'permission:')), $verb . ' ' . $route);
                $checked++;
            }
        }

        $this->assertGreaterThan(3, $checked);
    }

    public function testAnOfferAlsoNeedsTheDiscountsPermission(): void
    {
        $productId = $this->makeProduct('W-1');
        $this->listWith(null, [$productId]);
        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access', 'wishlist.manage');

        $ranking = $this->actingAs($user)->get('admin/wishlist');
        $ranking->assertOK();
        $ranking->assertSee('Produkt W-1');
        $ranking->assertDontSee(lang('Wishlist.admin.offerButton'));

        $this->actingAs($user)->get('admin/wishlist/products/' . $productId . '/offer')->assertRedirect();
        $this->postAs($user, 'admin/wishlist/products/' . $productId . '/offer', ['code' => 'MINTED'] + (new WishlistOffers())->defaults())->assertRedirect();
        $this->dontSeeInDatabase('discounts', ['code' => 'MINTED']);
        $this->seeNumRecords(0, 'wishlist_offers', []);
    }

    public function testTheRankingShowsListsAccountsAndGuests(): void
    {
        $productId = $this->makeProduct('W-POP');
        $user      = $this->makeUser();
        $this->customerOf($user, true);
        $this->listWith($user, [$productId]);
        $this->listWith(null, [$productId]);

        $result = $this->actingAs($this->admin())->get('admin/wishlist');

        $result->assertOK();
        $result->assertSee('Produkt W-POP');
        $this->assertStringContainsString('data-wishlist-row="' . $productId . '"', (string) $result->response()->getBody());
        $result->assertSee(lang('Wishlist.admin.offerButton'));
        $result->assertSee(lang('Wishlist.admin.lastDays', [30]));
    }

    public function testThePeriodFilterAnswersHtmxWithTheTable(): void
    {
        $this->listWith(null, [$this->makeProduct('W-1')]);

        $result = $this->withHeaders(['HX-Request' => 'true'])->actingAs($this->admin())->get('admin/wishlist?period=0');

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('<div id="wishlist-table">', $body);
        $this->assertStringNotContainsString('<html', $body);
        $this->assertStringContainsString('Produkt W-1', $body);
    }

    public function testTheOfferFormOpensInPlaceAndCreatesTheCoupon(): void
    {
        $productId = $this->makeProduct('W-1');
        $user      = $this->makeUser();
        $customer  = $this->customerOf($user, true);
        $this->listWith($user, [$productId]);
        $admin = $this->admin();

        $form = $this->withHeaders(['HX-Request' => 'true'])->actingAs($admin)->get('admin/wishlist/products/' . $productId . '/offer');
        $form->assertOK();
        $form->assertSee('data-wishlist-offer-form');
        $this->assertStringContainsString('<tr id="wishlist-offer-' . $productId . '"', (string) $form->response()->getBody());
        $this->assertStringNotContainsString('<html', (string) $form->response()->getBody());

        $offers = new WishlistOffers();
        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($admin, 'admin/wishlist/products/' . $productId . '/offer', ['code' => 'FAV-TEST', 'percent' => '20'] + $offers->defaults());

        $result->assertOK();
        $result->assertSee('data-wishlist-offer-done');
        $result->assertSee(lang('Wishlist.offer.createdAndQueued', ['FAV-TEST', 1]));
        $this->seeInDatabase('discounts', ['code' => 'FAV-TEST', 'value' => 2000, 'scope' => 'products']);
        $this->seeInDatabase('wishlist_offers', ['product_id' => $productId, 'emailed' => 1, 'created_by' => $admin->id]);
        $this->seeInDatabase('wishlist_offer_recipients', ['customer_id' => $customer]);
    }

    public function testAnInvalidOfferShowsTheErrorsOnThePage(): void
    {
        $productId = $this->makeProduct('W-1');
        $offers    = new WishlistOffers();

        $result = $this->postAs($this->admin(), 'admin/wishlist/products/' . $productId . '/offer', ['percent' => '0'] + $offers->defaults());

        $result->assertOK();
        $result->assertSee(lang('Wishlist.offer.errors.percent'));
        $this->seeNumRecords(0, 'discounts', []);
    }

    public function testAPlainSubmitRedirectsToTheRanking(): void
    {
        $productId = $this->makeProduct('W-1');

        $result = $this->postAs($this->admin(), 'admin/wishlist/products/' . $productId . '/offer', ['code' => 'PLAIN', 'send' => ''] + (new WishlistOffers())->defaults());

        $result->assertRedirectTo(url_to('admin-wishlist'));
        $this->seeInDatabase('wishlist_offers', ['product_id' => $productId, 'emailed' => 0]);
    }

    public function testAnUnknownProductIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->actingAs($this->admin())->get('admin/wishlist/products/999999/offer');
    }

    public function testTheProductEditShowsHowManyListsHoldIt(): void
    {
        $productId = $this->makeProduct('W-1');
        $this->listWith(null, [$productId]);
        $this->listWith($this->makeUser(), [$productId]);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products/' . $productId);

        $result->assertOK();
        $this->assertStringContainsString('data-wishlist-count', (string) $result->response()->getBody());
        $result->assertSee(lang('Wishlist.admin.onLists', [2]));
    }

    public function testSettingsAreForSuperadmins(): void
    {
        $this->actingAs($this->admin())->get('admin/wishlist/settings')->assertRedirect();

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/wishlist/settings', ['maxItems' => '12']);

        $result->assertRedirectTo(url_to('admin-wishlist-settings'));
        $config = Wishlist::current();
        // Not posted: an unticked box
        $this->assertFalse($config->guestsEnabled);
        $this->assertSame(12, $config->maxItems);

        $invalid = $this->postAs($this->userInGroup('superadmin'), 'admin/wishlist/settings', ['guestsEnabled' => '1', 'maxItems' => '0']);
        $invalid->assertOK();
        $this->assertSame(12, Wishlist::current()->maxItems);
    }
}
