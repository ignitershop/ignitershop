<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Account\Cells\DashboardAddresses;
use IgniterShop\Account\Services\AccountService;
use IgniterShop\Core\Config\Slots;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Testing\Payments\OnlineGatewayFixtures;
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
    use OnlineGatewayFixtures;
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
        $this->forgetOnlineGateway();

        parent::tearDown();
    }

    public function testANewCustomerSeesNoCells(): void
    {
        $result = $this->actingAs($this->makeCustomerUser())->get('account');

        $result->assertOK();
        $result->assertDontSee('data-dashboard-cells');
    }

    public function testTheDashboardListsTheSectionsAsThePhoneMenu(): void
    {
        $body = (string) $this->actingAs($this->makeCustomerUser())->get('account')->getBody();

        $this->assertSame(1, preg_match('#<nav[^>]*data-account-menu.*?</nav>#s', $body, $menu));

        foreach (['account-profile', 'account-addresses', 'account-orders', 'account-wishlist', 'account-privacy'] as $route) {
            $this->assertStringContainsString('href="' . url_to($route) . '"', $menu[0]);
        }
        $this->assertStringContainsString(lang('Account.nav.logout'), $menu[0]);
        $this->assertStringNotContainsString('href="' . url_to('account') . '"', $menu[0]);
        $this->assertStringNotContainsString('data-back-to-account', $body);
    }

    public function testASectionPageHasABackLinkToTheDashboard(): void
    {
        $user = $this->makeCustomerUser();

        foreach (['account/profile', 'account/addresses', 'account/orders', 'account/wishlist', 'account/privacy'] as $path) {
            $body = (string) $this->actingAs($user)->get($path)->getBody();

            $this->assertStringContainsString('data-back-to-account', $body, $path);
            $this->assertStringNotContainsString('data-account-menu', $body, $path);
        }
    }

    public function testAPageBelowASectionKeepsItsOwnBackLinkOnly(): void
    {
        $body = (string) $this->actingAs($this->makeCustomerUser())->get('account/addresses/new')->getBody();

        $this->assertStringContainsString('data-back-to-addresses', $body);
        $this->assertStringNotContainsString('data-back-to-account', $body);
    }

    public function testTheLatestOrderNumberIsTheStretchedLinkOfTheCard(): void
    {
        $this->seedShop();
        $user   = $this->makeCustomerUser('jana@example.com');
        $latest = $this->orderFor($user);

        $card = $this->card($this->actingAs($user)->get('account')->getBody());

        $link = '<a href="' . url_to('account-order', $latest->public_id) . '"';
        $this->assertSame(
            1,
            preg_match('#' . preg_quote($link, '#') . '[^>]*after:absolute[^>]*>.*?' . $latest->number . '</a>#s', $card),
        );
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
        $card = $this->card($result->getBody());
        // A bank transfer awaits the customer's payment: the link says "Pay"
        $this->assertStringContainsString(lang('Orders.dashboard.pay'), $card);
        $this->assertStringContainsString(url_to('account-order', $latest->public_id), html_entity_decode($card));
        $this->assertStringNotContainsString('data-order-status', $card);
    }

    public function testCashOnDeliveryAndPaidOrdersOnlyOfferToShowTheOrder(): void
    {
        $this->seedShop();
        $user = $this->makeCustomerUser('jana@example.com');
        $this->orderFor($user, ['paymentMethodCode' => 'cash_on_delivery']);

        $card = $this->card($this->actingAs($user)->get('account')->getBody());
        $this->assertStringContainsString(lang('Orders.dashboard.view'), $card);
        $this->assertStringNotContainsString(lang('Orders.dashboard.pay'), $card);

        $paid = $this->orderFor($user);
        db_connect()->table('orders')->where('id', $paid->id)->update(['payment_status' => 'paid']);

        $card = $this->card($this->actingAs($user)->get('account')->getBody());
        $this->assertStringContainsString(lang('Orders.dashboard.view'), $card);
        $this->assertStringNotContainsString(lang('Orders.dashboard.pay'), $card);
    }

    public function testAFailedOnlinePaymentCanBeRetried(): void
    {
        $this->seedShop();
        $this->enableOnlineGateway();
        $user  = $this->makeCustomerUser('jana@example.com');
        $order = $this->orderFor($user, ['paymentMethodCode' => 'online']);
        db_connect()->table('orders')->where('id', $order->id)->update(['payment_status' => 'failed']);

        $card = $this->card($this->actingAs($user)->get('account')->getBody());

        $this->assertStringContainsString(lang('Orders.dashboard.pay'), $card);
    }

    public function testACancelledLatestOrderShowsItsStatus(): void
    {
        $this->seedShop();
        $user  = $this->makeCustomerUser('jana@example.com');
        $order = $this->orderFor($user);
        db_connect()->table('orders')->where('id', $order->id)->update(['status' => 'cancelled']);

        $card = $this->card($this->actingAs($user)->get('account')->getBody());

        $this->assertStringContainsString('data-order-status', $card);
        $this->assertStringContainsString(lang('Orders.status.cancelled'), $card);
        $this->assertStringNotContainsString('data-order-progress', $card);
        $this->assertStringNotContainsString(lang('Orders.dashboard.pay'), $card);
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

    public function testTheDefaultAddressesAreShownWithALinkToTheAddressesPage(): void
    {
        $user     = $this->makeCustomerUser();
        $customer = (new AccountService())->customerFor($user);
        $this->addressFor((int) $customer->id, 'shipping', 'Ship Name', true);
        $this->addressFor((int) $customer->id, 'billing', 'Bill Name', false);

        $result = $this->actingAs($user)->get('account');

        $result->assertOK();
        $result->assertSee('data-dashboard-addresses');
        $result->assertSee('Ship Name');
        $result->assertDontSee('Bill Name');
        $result->assertSee(url_to('account-addresses'));
    }

    public function testWithoutAnAddressThereIsNoAddressBlock(): void
    {
        $result = $this->actingAs($this->makeCustomerUser())->get('account');

        $result->assertOK();
        $result->assertDontSee('data-dashboard-addresses');
    }

    public function testTheHelpLineFollowsTheMailSwitch(): void
    {
        $config = config(Mail::class);
        $kept   = $config->emailHelpLine;
        $user   = $this->makeCustomerUser();

        try {
            $config->emailHelpLine = false;
            $this->actingAs($user)->get('account')->assertDontSee('data-dashboard-help');

            $config->emailHelpLine = true;
            $result                = $this->actingAs($user)->get('account');
            $result->assertSee('data-dashboard-help');
            $result->assertSee(lang('Mail.account.helpLine'));
        } finally {
            $config->emailHelpLine = $kept;
        }
    }

    public function testADisabledCellLeavesTheDashboard(): void
    {
        $user     = $this->makeCustomerUser();
        $customer = (new AccountService())->customerFor($user);
        $this->addressFor((int) $customer->id, 'shipping', 'Ship Name', true);
        $config = config(Slots::class);
        $kept   = $config->disabled;

        try {
            $config->disabled = [DashboardAddresses::class . '::dashboard'];
            $this->actingAs($user)->get('account')->assertDontSee('data-dashboard-addresses');
        } finally {
            $config->disabled = $kept;
        }
    }

    private function addressFor(int $customerId, string $type, string $name, bool $default): void
    {
        db_connect()->table('customer_addresses')->insert([
            'customer_id' => $customerId, 'type' => $type, 'name' => $name, 'street' => 'Main 1', 'city' => 'Town',
            'zip'         => '81101', 'country_code' => 'SK', 'is_default' => $default ? 1 : 0,
            'created_at'  => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function orderFor(User $user, array $overrides = []): Order
    {
        return $this->placeOrder(
            [$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1],
            ['email' => (string) $user->getEmail(), 'userId' => (int) $user->id] + $overrides,
        );
    }

    /**
     * The latest order card, so assertions do not match the recent orders
     * table below it.
     */
    private function card(?string $body): string
    {
        $this->assertSame(1, preg_match('#<section[^>]*data-dashboard-order=.*?</section>#s', (string) $body, $match));

        return $match[0];
    }
}
