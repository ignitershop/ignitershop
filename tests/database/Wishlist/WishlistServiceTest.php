<?php

declare(strict_types=1);

namespace Tests\Database\Wishlist;

use CodeIgniter\Config\Services;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Wishlist\Exceptions\WishlistException;
use IgniterShop\Wishlist\Services\WishlistService;
use Tests\Support\Wishlist\WishlistFixtures;

/**
 * @internal
 */
final class WishlistServiceTest extends DatabaseTestCase
{
    use CartFixtures;
    use WishlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withWishlistCookie(null);
        // Cookies set by an earlier test
        Services::resetSingle('response');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        auth()->logout();
        WishlistService::clearCache();

        parent::tearDown();
    }

    public function testAGuestsFirstSaveCreatesTheListAndItsCookie(): void
    {
        $productId = $this->makeProduct('W-1');
        $service   = new WishlistService(config: $this->wishlistConfig());

        $this->assertNull($service->current());
        $this->assertTrue($service->toggle($productId));

        $cookie = service('response')->getCookie('wishlist');
        $this->assertInstanceOf(Cookie::class, $cookie);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $cookie->getValue());
        $this->assertTrue($cookie->isHTTPOnly());
        $this->assertSame('Lax', $cookie->getSameSite());
        $this->seeInDatabase('wishlists', ['public_id' => $cookie->getValue(), 'user_id' => null]);
        $this->seeInDatabase('wishlist_items', ['product_id' => $productId]);
    }

    public function testToggleSavesAndRemovesAndTheCookieFindsTheList(): void
    {
        $productId = $this->makeProduct('W-1');
        $wishlist  = $this->listWith(null, [$productId]);
        $this->withWishlistCookie($wishlist->public_id);
        $service = new WishlistService(config: $this->wishlistConfig());

        $this->assertTrue($service->isSaved($productId));
        $this->assertSame(1, $service->count());

        $this->assertFalse($service->toggle($productId));
        $this->assertFalse($service->isSaved($productId));
        $this->dontSeeInDatabase('wishlist_items', ['wishlist_id' => $wishlist->id]);

        $this->assertTrue($service->toggle($productId));
        $this->assertSame([$productId], $service->savedProductIds());
    }

    public function testTheVariantIsKeptOnlyWhenItBelongsToTheProduct(): void
    {
        $productId = $this->makeProduct('W-1');
        $otherId   = $this->makeVariant('W-2', 500);
        $wishlist  = $this->listWith(null, []);
        $service   = new WishlistService(config: $this->wishlistConfig());
        $ownId     = (int) $this->grabFromDatabase('product_variants', 'id', ['product_id' => $productId]);

        $service->add($wishlist, $productId, $otherId);
        $this->seeInDatabase('wishlist_items', ['product_id' => $productId, 'variant_id' => null]);

        $service->add($wishlist, $productId, $ownId);
        $this->seeInDatabase('wishlist_items', ['product_id' => $productId, 'variant_id' => $ownId]);
        $this->seeNumRecords(1, 'wishlist_items', ['wishlist_id' => $wishlist->id]);
    }

    public function testOnlyActiveProductsCanBeSaved(): void
    {
        $draft   = $this->makeProduct('W-D', status: 'draft');
        $service = new WishlistService(config: $this->wishlistConfig());

        $this->expectException(WishlistException::class);

        $service->toggle($draft);
    }

    public function testAListHoldsAtMostMaxItems(): void
    {
        $config           = $this->wishlistConfig();
        $config->maxItems = 2;
        $service          = new WishlistService(config: $config);
        $wishlist         = $service->create();

        $service->add($wishlist, $this->makeProduct('W-1'));
        $service->add($wishlist, $this->makeProduct('W-2'));

        try {
            $service->add($wishlist, $this->makeProduct('W-3'));
            $this->fail('A third product was saved.');
        } catch (WishlistException $e) {
            $this->assertSame(lang('Wishlist.errors.full', [2]), $e->getErrors()['wishlist']);
        }

        $this->seeNumRecords(2, 'wishlist_items', ['wishlist_id' => $wishlist->id]);
    }

    public function testGuestsCannotKeepAListWhenSwitchedOff(): void
    {
        $config                = $this->wishlistConfig();
        $config->guestsEnabled = false;
        $guestList             = $this->listWith(null, [$this->makeProduct('W-1')]);
        $this->withWishlistCookie($guestList->public_id);
        $service = new WishlistService(config: $config);

        $this->assertFalse($service->isAvailable());
        $this->assertNull($service->current());
        $this->assertSame(0, $service->count());

        $this->expectException(WishlistException::class);

        $service->toggle($this->makeProduct('W-2'));
    }

    public function testASignedInCustomerUsesTheAccountsListNotTheCookie(): void
    {
        $user      = $this->makeUser();
        $productId = $this->makeProduct('W-1');
        $guestList = $this->listWith(null, [$this->makeProduct('W-2')]);
        auth()->login($user);
        // A guest cookie left in the browser after the login
        $this->withWishlistCookie($guestList->public_id);

        $service = new WishlistService(config: $this->wishlistConfig());
        $this->assertNull($service->current());
        $service->toggle($productId);

        $this->seeInDatabase('wishlists', ['user_id' => $user->id]);
        $this->assertSame([$productId], $service->savedProductIds());
        // No guest cookie for an account's list (the login only deleted one)
        $this->assertSame('', service('response')->getCookie('wishlist')?->getValue() ?? '');
        $this->seeInDatabase('wishlists', ['id' => $guestList->id, 'user_id' => null]);
    }

    public function testAnAccountsListIsNotShownThroughItsPublicId(): void
    {
        $user     = $this->makeUser();
        $userList = $this->listWith($user, [$this->makeProduct('W-1')]);
        $this->withWishlistCookie($userList->public_id);

        $this->assertNull((new WishlistService(config: $this->wishlistConfig()))->current());
    }

    public function testLoginMergesTheGuestListIntoTheAccountsList(): void
    {
        $user   = $this->makeUser();
        $shared = $this->makeProduct('W-1');
        $own    = $this->makeProduct('W-2');
        $guest  = $this->makeProduct('W-3');

        $userList  = $this->listWith($user, [$shared, $own]);
        $guestList = $this->listWith(null, [$shared, $guest]);
        $this->withWishlistCookie($guestList->public_id);

        (new WishlistService(config: $this->wishlistConfig()))->handleLogin($user);

        $this->dontSeeInDatabase('wishlists', ['id' => $guestList->id]);
        $this->seeNumRecords(3, 'wishlist_items', ['wishlist_id' => $userList->id]);
        $this->seeInDatabase('wishlist_items', ['wishlist_id' => $userList->id, 'product_id' => $guest]);
        // The cookie is forgotten
        $this->assertSame('', service('response')->getCookie('wishlist')?->getValue());
    }

    public function testTheMergeStopsAtMaxItems(): void
    {
        $config           = $this->wishlistConfig();
        $config->maxItems = 2;
        $user             = $this->makeUser();
        $userList         = $this->listWith($user, [$this->makeProduct('W-1')]);
        $guestList        = $this->listWith(null, [$this->makeProduct('W-2'), $this->makeProduct('W-3')]);

        (new WishlistService(config: $config))->mergeIntoUser((int) $user->id, $guestList);

        $this->seeNumRecords(2, 'wishlist_items', ['wishlist_id' => $userList->id]);
        $this->dontSeeInDatabase('wishlists', ['id' => $guestList->id]);
    }

    public function testWithoutAnAccountListTheGuestListBecomesTheAccounts(): void
    {
        $user      = $this->makeUser();
        $guestList = $this->listWith(null, [$this->makeProduct('W-1')]);
        $this->withWishlistCookie($guestList->public_id);

        Events::trigger('login', $user);

        $this->seeInDatabase('wishlists', ['id' => $guestList->id, 'user_id' => $user->id]);
    }

    public function testLoginNeverTakesAnotherAccountsList(): void
    {
        $owner     = $this->makeUser();
        $intruder  = $this->makeUser();
        $ownerList = $this->listWith($owner, [$this->makeProduct('W-1')]);
        $this->withWishlistCookie($ownerList->public_id);

        (new WishlistService(config: $this->wishlistConfig()))->handleLogin($intruder);

        $this->seeInDatabase('wishlists', ['id' => $ownerList->id, 'user_id' => $owner->id]);
        $this->dontSeeInDatabase('wishlists', ['user_id' => $intruder->id]);
    }

    public function testPruneDeletesOnlyOldGuestLists(): void
    {
        $user = $this->makeUser();

        Time::setTestNow('2026-01-01 10:00:00');
        $oldGuest   = $this->listWith(null, [$this->makeProduct('W-1')]);
        $oldAccount = $this->listWith($user, []);

        Time::setTestNow('2026-09-01 10:00:00');
        $recent = $this->listWith(null, []);

        $this->assertSame(1, (new WishlistService(config: $this->wishlistConfig()))->prune(180));

        $this->dontSeeInDatabase('wishlists', ['id' => $oldGuest->id]);
        $this->dontSeeInDatabase('wishlist_items', ['wishlist_id' => $oldGuest->id]);
        $this->seeInDatabase('wishlists', ['id' => $oldAccount->id]);
        $this->seeInDatabase('wishlists', ['id' => $recent->id]);
    }

    public function testDeletingTheAccountDeletesItsList(): void
    {
        $user     = $this->makeUser();
        $wishlist = $this->listWith($user, [$this->makeProduct('W-1')]);

        model(UserModel::class, false)->delete($user->id, true);

        $this->dontSeeInDatabase('wishlists', ['id' => $wishlist->id]);
    }
}
