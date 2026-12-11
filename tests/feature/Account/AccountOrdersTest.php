<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Account\Config\Account as AccountConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Testing\Payments\OnlineGatewayFixtures;
use Tests\Support\Account\AccountFixtures;

/**
 * The order list in the account: the number and the card open the order, and
 * the pager shows page numbers.
 *
 * @internal
 */
final class AccountOrdersTest extends DatabaseTestCase
{
    use AccountFixtures;
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;
    use OnlineGatewayFixtures;
    use OrderFixtures;
    use SignsUrls;

    private int $perPage;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->setUpAccountServices();
        $this->useSigningKey();
        $this->perPage = config(AccountConfig::class)->ordersPerPage;
    }

    protected function tearDown(): void
    {
        config(AccountConfig::class)->ordersPerPage = $this->perPage;
        $this->tearDownAccountServices();
        $this->restoreSigningKey();
        $this->forgetOnlineGateway();

        parent::tearDown();
    }

    public function testTheOrderNumberIsTheStretchedLinkOfTheCard(): void
    {
        $this->seedShop();
        $user  = $this->makeCustomerUser('jana@example.com');
        $order = $this->orderFor($user);

        $result = $this->actingAs($user)->get('account/orders');

        $result->assertOK();
        $link = '<a href="' . url_to('account-order', $order->public_id) . '"';
        $this->assertSame(
            1,
            preg_match('#' . preg_quote($link, '#') . '[^>]*after:absolute[^>]*>.*?' . $order->number . '</a>#s', (string) $result->getBody()),
        );
    }

    public function testThePagerShowsPageNumbersWithGaps(): void
    {
        $this->seedShop();
        $user                                       = $this->makeCustomerUser('jana@example.com');
        config(AccountConfig::class)->ordersPerPage = 1;

        for ($i = 0; $i < 9; $i++) {
            $this->orderFor($user);
        }

        $result = $this->actingAs($user)->get('account/orders?page=5');

        $result->assertOK();
        $body  = (string) $result->getBody();
        $start = strpos($body, 'aria-label="' . lang('Account.orders.pageOf', [5, 9]) . '"');
        $this->assertNotFalse($start, 'The pager is on the page');
        $pager = substr($body, $start, (int) strpos($body, '</nav>', $start) - $start);
        $this->assertMatchesRegularExpression('#<span[^>]*aria-current="page"[^>]*>.*?5</span>#s', $pager);
        $this->assertSame(1, preg_match('#&hellip;|…#u', $pager), 'The pager has a gap');
        $this->assertStringContainsString('?page=1"', $pager);
        $this->assertStringContainsString('?page=9"', $pager);
    }

    public function testTheDefaultPageSizeIsTen(): void
    {
        $this->assertSame(10, (new AccountConfig())->ordersPerPage);
    }

    private function orderFor(User $user): Order
    {
        return $this->placeOrder(
            [$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1],
            ['email' => (string) $user->getEmail(), 'userId' => (int) $user->id],
        );
    }
}
