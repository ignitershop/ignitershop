<?php

declare(strict_types=1);

namespace Tests\Database\Wishlist;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Discounts\Data\DiscountRule;
use IgniterShop\Discounts\Services\DiscountRules;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Wishlist\Entities\Wishlist;
use IgniterShop\Wishlist\Exceptions\WishlistException;
use IgniterShop\Wishlist\Libraries\WishlistOfferMailer;
use IgniterShop\Wishlist\Services\WishlistOffers;
use IgniterShop\Wishlist\Services\WishlistService;
use Tests\Support\Wishlist\WishlistFixtures;

/**
 * @internal
 */
final class WishlistOffersTest extends DatabaseTestCase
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
        Services::resetSingle('email');

        parent::tearDown();
    }

    public function testCreatesAProductCouponThroughTheDiscountsModule(): void
    {
        $productId = $this->makeProduct('W-1');

        $result = (new WishlistOffers())->create($productId, $this->input(['percent' => '15', 'usage_limit' => '50', 'send' => '']));

        $this->assertMatchesRegularExpression('/^FAV-[A-Z2-9]{8}$/', $result['code']);
        $this->assertSame(0, $result['queued']);
        $this->seeInDatabase('discounts', [
            'id'                       => $result['discount_id'],
            'code'                     => $result['code'],
            'type'                     => 'percentage',
            'value'                    => 1500,
            'scope'                    => 'products',
            'usage_limit'              => 50,
            'usage_limit_per_customer' => 1,
            'logged_in_only'           => 1,
            'is_active'                => 1,
        ]);
        $this->seeInDatabase('discount_products', ['discount_id' => $result['discount_id'], 'product_id' => $productId]);
        $this->seeInDatabase('discount_translations', ['discount_id' => $result['discount_id'], 'locale' => Locales::default(), 'name' => lang('Wishlist.offer.discountName', ['Produkt W-1'])]);
        $this->seeInDatabase('wishlist_offers', ['id' => $result['offer_id'], 'product_id' => $productId, 'discount_id' => $result['discount_id'], 'emailed' => 0]);
        $this->assertInstanceOf(DiscountRule::class, (new DiscountRules())->byCode($result['code']));
    }

    public function testAFixedAmountWithItsOwnCode(): void
    {
        $productId = $this->makeProduct('W-1');

        $result = (new WishlistOffers())->create($productId, $this->input(['type' => 'fixed_amount', 'percent' => '', 'amount' => '5,50', 'code' => 'fav-table']));

        $this->assertSame('FAV-TABLE', $result['code']);
        $this->seeInDatabase('discounts', ['code' => 'FAV-TABLE', 'type' => 'fixed_amount', 'value' => 550]);
    }

    public function testRefusesInvalidOffers(): void
    {
        $productId = $this->makeProduct('W-1');
        $offers    = new WishlistOffers();

        foreach ([
            ['percent' => '150'],
            ['type' => 'fixed_amount', 'amount' => 'abc'],
            ['type' => 'free_shipping'],
            ['ends_at' => ''],
            ['ends_at' => Time::now()->subDays(1)->format(WishlistOffers::DATETIME_INPUT), 'starts_at' => ''],
            ['code' => 'BAD CODE!'],
        ] as $overrides) {
            try {
                $offers->create($productId, $this->input($overrides));
                $this->fail('Accepted ' . json_encode($overrides));
            } catch (WishlistException $e) {
                $this->assertNotSame([], $e->getErrors());
            }
        }

        $this->seeNumRecords(0, 'discounts', []);
        $this->seeNumRecords(0, 'wishlist_offers', []);
    }

    public function testATakenCodeIsRefused(): void
    {
        $productId = $this->makeProduct('W-1');
        $offers    = new WishlistOffers();
        $offers->create($productId, $this->input(['code' => 'SAME']));

        $this->expectException(WishlistException::class);

        $offers->create($productId, $this->input(['code' => 'SAME']));
    }

    public function testOnlyConsentingCustomersAreQueuedAndOnlyOnce(): void
    {
        $productId  = $this->makeProduct('W-1');
        $consenting = $this->makeUser();
        $silent     = $this->makeUser();
        $customerId = $this->customerOf($consenting, true);
        $this->customerOf($silent, false);
        $this->listWith($consenting, [$productId]);
        $this->listWith($silent, [$productId]);
        $this->listWith(null, [$productId]);

        $result = (new WishlistOffers())->create($productId, $this->input());

        $this->assertSame(1, $result['queued']);
        $this->seeInDatabase('wishlist_offer_recipients', ['offer_id' => $result['offer_id'], 'customer_id' => $customerId, 'sent_at' => null]);
        $this->seeNumRecords(1, 'wishlist_offer_recipients', []);
        $this->seeNumRecords(1, 'queue_jobs', ['queue' => 'emails']);
        $payload = json_decode((string) $this->grabFromDatabase('queue_jobs', 'payload', ['queue' => 'emails']), true);
        $this->assertSame(WishlistOfferMailer::JOB, $payload['job'] ?? null);
        $this->assertSame(['offer_id' => $result['offer_id'], 'customer_id' => $customerId], $payload['data'] ?? null);

        // Queued again: nobody twice
        $this->assertSame(0, (new WishlistOfferMailer())->queueOffer($result['offer_id']));
    }

    public function testTheEmailCarriesTheCodeAndTheUnsubscribeLink(): void
    {
        [$offer, $customerId] = $this->offerForConsentingCustomer();
        $mock                 = new MockEmail(config(Email::class));
        Services::injectMock('email', $mock);

        $this->assertTrue((new WishlistOfferMailer())->send($offer['offer_id'], $customerId));

        $this->assertSame(['customer-' . $this->grabFromDatabase('customers', 'user_id', ['id' => $customerId]) . '@example.com'], $mock->archive['recipients']);
        $this->assertSame(lang('Wishlist.mail.subject', ['Produkt W-1']), $mock->archive['subject']);
        $body = (string) $mock->archive['body'];
        $this->assertStringContainsString($offer['code'], $body);
        $this->assertStringContainsString('data-wishlist-unsubscribe', $body);
        $this->assertStringContainsString(esc(url_to('wishlist-unsubscribe', $customerId) . '?signature=', 'attr'), $body);
        $this->assertStringContainsString('data-mail-brand', $body);
        $headers = $mock->archive['headers'];
        $this->assertMatchesRegularExpression('#^<https?://.+/wishlist/unsubscribe/' . $customerId . '\?[^>]*signature=[^>]+>$#', (string) $headers['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
        $this->dontSeeInDatabase('wishlist_offer_recipients', ['customer_id' => $customerId, 'sent_at' => null]);

        // Sent once only
        $this->assertFalse((new WishlistOfferMailer())->send($offer['offer_id'], $customerId));
    }

    public function testNothingIsSentAfterConsentIsWithdrawnOrTheProductRemoved(): void
    {
        Services::injectMock('email', new MockEmail(config(Email::class)));

        [$offer, $customerId] = $this->offerForConsentingCustomer();
        (new CustomerService())->recordMarketingConsent($customerId, false);
        $this->assertFalse((new WishlistOfferMailer())->send($offer['offer_id'], $customerId));

        [$offer, $customerId, $wishlist, $productId] = $this->offerForConsentingCustomer('W-2');
        (new WishlistService(config: $this->wishlistConfig()))->remove($wishlist, $productId);
        $this->assertFalse((new WishlistOfferMailer())->send($offer['offer_id'], $customerId));
    }

    public function testNothingIsSentForADisabledCoupon(): void
    {
        Services::injectMock('email', new MockEmail(config(Email::class)));
        [$offer, $customerId] = $this->offerForConsentingCustomer();
        db_connect()->table('discounts')->where('id', $offer['discount_id'])->update(['is_active' => 0]);

        $this->assertFalse((new WishlistOfferMailer())->send($offer['offer_id'], $customerId));
    }

    /**
     * An e-mailed offer for a product a consenting customer saved.
     *
     * @return array{0: array{offer_id: int, discount_id: int, code: string, queued: int}, 1: int, 2: Wishlist, 3: int}
     */
    private function offerForConsentingCustomer(string $sku = 'W-1'): array
    {
        $productId  = $this->makeProduct($sku);
        $user       = $this->makeUser();
        $customerId = $this->customerOf($user, true);
        $wishlist   = $this->listWith($user, [$productId]);
        $offer      = (new WishlistOffers())->create($productId, $this->input());
        $this->assertSame(1, $offer['queued']);

        return [$offer, $customerId, $wishlist, $productId];
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function input(array $overrides = []): array
    {
        $offers = new WishlistOffers();

        return $offers->normalize($overrides + $offers->defaults());
    }
}
