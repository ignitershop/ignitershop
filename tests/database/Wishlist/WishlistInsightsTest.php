<?php

declare(strict_types=1);

namespace Tests\Database\Wishlist;

use CodeIgniter\I18n\Time;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Wishlist\Services\WishlistInsights;
use Tests\Support\Wishlist\WishlistFixtures;

/**
 * @internal
 */
final class WishlistInsightsTest extends DatabaseTestCase
{
    use CartFixtures;
    use WishlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testRanksProductsByListsAndSplitsAccountsAndGuests(): void
    {
        $popular = $this->makeProduct('W-POP');
        $niche   = $this->makeProduct('W-NICHE');
        $first   = $this->makeUser();
        $second  = $this->makeUser();

        $this->listWith($first, [$popular, $niche]);
        $this->listWith($second, [$popular]);
        $this->listWith(null, [$popular]);

        $result = (new WishlistInsights())->ranking(0, 1, 25, Locales::default());

        $this->assertSame(2, $result['total']);
        $this->assertSame([$popular, $niche], array_column($result['rows'], 'product_id'));
        $this->assertSame(3, $result['rows'][0]['lists']);
        $this->assertSame(2, $result['rows'][0]['members']);
        $this->assertSame(1, $result['rows'][0]['guests']);
        $this->assertSame('Produkt W-POP', $result['rows'][0]['name']);
        $this->assertSame('W-POP', $result['rows'][0]['sku']);
    }

    public function testThePeriodCountsOnlyRecentSaves(): void
    {
        $old    = $this->makeProduct('W-OLD');
        $recent = $this->makeProduct('W-NEW');

        Time::setTestNow('-60 days');
        $this->listWith(null, [$old]);
        Time::setTestNow();
        $this->listWith(null, [$recent]);

        $insights = new WishlistInsights();

        $this->assertSame([$recent], array_column($insights->ranking(30, 1, 25, Locales::default())['rows'], 'product_id'));
        $this->assertSame(2, $insights->ranking(90, 1, 25, Locales::default())['total']);
        $this->assertSame(2, $insights->ranking(0, 1, 25, Locales::default())['total']);
    }

    public function testOnlyConsentingLiveCustomersWithAnAccountAreReachable(): void
    {
        $productId  = $this->makeProduct('W-1');
        $consenting = $this->makeUser();
        $silent     = $this->makeUser();
        $erased     = $this->makeUser();
        $noCustomer = $this->makeUser();

        $consentingCustomer = $this->customerOf($consenting, true);
        $this->customerOf($silent, false);
        $this->customerOf($erased, true, anonymised: true);

        foreach ([$consenting, $silent, $erased, $noCustomer, null] as $user) {
            $this->listWith($user, [$productId]);
        }

        $insights = new WishlistInsights();

        $this->assertSame([$productId => 1], $insights->reachable([$productId]));
        $this->assertSame([['customer_id' => $consentingCustomer, 'locale' => Locales::default()]], $insights->recipients($productId));
        $this->assertSame(5, $insights->ranking(0, 1, 25, Locales::default())['rows'][0]['lists']);
        $this->assertSame(1, $insights->ranking(0, 1, 25, Locales::default())['rows'][0]['reachable']);
        $this->assertTrue($insights->mayEmail($consentingCustomer, $productId));
    }

    public function testCountsTheListsOfAProduct(): void
    {
        $productId = $this->makeProduct('W-1');
        $this->listWith(null, [$productId]);
        $this->listWith($this->makeUser(), [$productId]);

        $this->assertSame(2, (new WishlistInsights())->countForProduct($productId));
        $this->assertSame(0, (new WishlistInsights())->countForProduct($this->makeProduct('W-2')));
    }
}
