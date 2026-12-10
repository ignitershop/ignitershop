<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Tests\Support\Account\AccountFixtures;
use Tests\Support\Wishlist\WishlistFixtures;

/**
 * The cells other domains add to the account dashboard (slot
 * `account.dashboard`): the latest order from Orders and the saved products
 * from Wishlist.
 *
 * @internal
 */
final class AccountDashboardTest extends DatabaseTestCase
{
    use AccountFixtures;
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;
    use OrderFixtures;
    use SignsUrls;
    use WishlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->setUpAccountServices();
        $this->useSigningKey();
    }

    protected function tearDown(): void
    {
        $this->tearDownAccountServices();
        $this->restoreSigningKey();

        parent::tearDown();
    }

    public function testANewCustomerSeesNoCells(): void
    {
        $result = $this->actingAs($this->makeCustomerUser())->get('account');

        $result->assertOK();
        $result->assertDontSee('data-dashboard-cells');
    }

    public function testTheLatestOrderShowsItsProgressAndPayLink(): void
    {
        $this->seedShop();
        $user = $this->makeCustomerUser('jana@example.com');
        $this->orderFor($user);
        $latest = $this->orderFor($user);

        $result = $this->actingAs($user)->get('account');

        $result->assertOK();
        $body = (string) $result->getBody();
        $this->assertStringContainsString('data-dashboard-order="' . $latest->number . '"', $body);
        $result->assertSee('data-order-progress');
        $result->assertSee(lang('Orders.dashboard.latest'));
        // Awaiting payment: the link says "Pay"
        $result->assertSee(lang('Orders.dashboard.pay'));
        $result->assertSee(url_to('account-order', $latest->public_id));
    }

    public function testTheOtherCustomersOrderIsNotShown(): void
    {
        $this->seedShop();
        $theirs = $this->orderFor($this->makeCustomerUser('other@example.com'));

        $result = $this->actingAs($this->makeCustomerUser('jana@example.com'))->get('account');

        $result->assertOK();
        $result->assertDontSee('data-dashboard-order');
        $result->assertDontSee($theirs->number);
    }

    public function testTheWishlistCellCountsTheSavedProducts(): void
    {
        $this->seedShop();
        $user = $this->makeCustomerUser();
        $user->addGroup('customer');
        $this->listWith($user, [$this->makeProduct('W-1'), $this->makeProduct('W-2')]);

        $result = $this->actingAs($user)->get('account');

        $result->assertOK();
        $result->assertSee('data-dashboard-wishlist');
        $result->assertSee(lang('Wishlist.account.saved', [2]));
        $result->assertSee(url_to('account-wishlist'));
    }

    public function testAnEmptyWishlistLeavesNoCell(): void
    {
        $result = $this->actingAs($this->makeCustomerUser())->get('account');

        $result->assertOK();
        $result->assertDontSee('data-dashboard-wishlist');
    }

    private function orderFor(User $user): Order
    {
        return $this->placeOrder(
            [$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1],
            ['email' => (string) $user->getEmail(), 'userId' => (int) $user->id],
        );
    }
}
