<?php

declare(strict_types=1);

namespace Tests\Feature\Reviews;

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Reviews\Libraries\ReviewLinks;
use IgniterShop\Reviews\Models\ReviewModel;
use IgniterShop\Reviews\Services\ReviewService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Michalsn\CodeIgniterSignedUrl\Config\Services as SignedUrlServices;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Reviews\ReviewFixtures;

/**
 * @internal
 */
final class ReviewPagesTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;
    use OrderFixtures;
    use ReviewFixtures;
    use SignsUrls;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->withCartCookie(null);
        $this->useSigningKey();
    }

    protected function tearDown(): void
    {
        auth()->logout();
        $this->restoreSigningKey();
        Time::setTestNow();
        setting()->forget('Reviews.requestsEnabled');
        setting()->forget('Reviews.requireMarketingConsent');

        parent::tearDown();
    }

    public function testTheSignedLinkShowsAFormPerProduct(): void
    {
        $order = $this->orderOfTwo();

        $result = $this->get($this->relativeUrl((new ReviewLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Reviews.order.intro', [$order->number]));
        $this->assertSame(2, substr_count((string) $result->response()->getBody(), 'data-review-line'));
        $result->assertSee('Jana N.');
        // Photos ride along with the review: a multipart form with a file input
        $this->assertSame(2, substr_count((string) $result->response()->getBody(), 'name="photos[]" multiple accept="image/jpeg,image/png,image/webp"'));
        $this->assertStringContainsString('hx-encoding="multipart/form-data"', (string) $result->response()->getBody());
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function testWithoutASignatureTheOrderIsNotFound(): void
    {
        $order = $this->orderOfTwo();

        $this->expectException(PageNotFoundException::class);
        $this->get('review/' . $order->public_id);
    }

    public function testAnExpiredLinkSaysSo(): void
    {
        $order = $this->orderOfTwo();
        $url   = $this->relativeUrl((new ReviewLinks())->signedUrl($order));
        Time::setTestNow(Time::now()->addDays(120));

        $result = $this->get($url);

        $result->assertStatus(410);
        $result->assertSee(lang('Reviews.order.expired'));
    }

    public function testAnOrderNotSentYetCannotBeReviewed(): void
    {
        $order = $this->orderOfTwo(Status::Processing);

        $result = $this->get($this->relativeUrl((new ReviewLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Reviews.order.notYet'));
        $result->assertDontSee('data-review-line');
    }

    public function testSubmittingOverHtmxStoresAPendingReview(): void
    {
        $order  = $this->orderOfTwo();
        $url    = $this->relativeUrl((new ReviewLinks())->signedUrl($order));
        $itemId = (int) (new ReviewService())->reviewable($order)[0]['item']->id;

        $result = $this->withHeaders(['HX-Request' => 'true'])->postWithToken($url, [
            'order_item_id' => $itemId, 'rating' => '5', 'title' => 'Super', 'body' => 'Krásne spracovanie, sedí presne.', 'name' => 'Jana N.',
        ]);

        $result->assertOK();
        $result->assertSee(lang('Reviews.order.thanks'));
        $this->seeInDatabase('reviews', ['order_item_id' => $itemId, 'status' => 'pending', 'rating' => 5, 'ip_address' => '0.0.0.0']);
    }

    public function testAnInvalidReviewShowsTheErrors(): void
    {
        $order  = $this->orderOfTwo();
        $url    = $this->relativeUrl((new ReviewLinks())->signedUrl($order));
        $itemId = (int) (new ReviewService())->reviewable($order)[0]['item']->id;

        $result = $this->withHeaders(['HX-Request' => 'true'])->postWithToken($url, ['order_item_id' => $itemId, 'body' => 'Dlhý text recenzie.', 'name' => 'Jana']);

        $result->assertOK();
        $result->assertSee(lang('Reviews.errors.rating'));
        $result->assertSee('Dlhý text recenzie.');
        $this->dontSeeInDatabase('reviews', ['order_item_id' => $itemId]);
    }

    public function testTheProductPageShowsPublishedReviewsAndRating(): void
    {
        $order   = $this->orderOfTwo();
        $service = new ReviewService();
        $line    = $service->reviewable($order)[0];
        $review  = $service->submit($order, (int) $line['item']->id, ['rating' => '4', 'title' => 'Pekné', 'body' => 'Solid quality, fast delivery.', 'name' => 'Jana N.']);
        $service->reply($service->approve($review), 'Ďakujeme za dôveru.');
        $slug = (string) db_connect()->table('product_translations')->select('slug')->where(['product_id' => $line['productId'], 'locale' => Locales::default()])->get()->getRow('slug');

        $result = $this->get('p/' . $slug);
        $body   = (string) $result->response()->getBody();

        $result->assertOK();
        $this->assertStringContainsString('data-reviews', $body);
        $this->assertStringContainsString('Solid quality, fast delivery.', $body);
        $this->assertStringContainsString('Ďakujeme za dôveru.', $body);
        $this->assertStringContainsString(esc(lang('Reviews.verified')), $body);
        $this->assertStringContainsString('data-reviews-verified', $body);
        $this->assertStringContainsString('"aggregateRating":{"@type":"AggregateRating","ratingValue":4', $body);
    }

    #[DataProvider('provideTheReviewHintsPromiseAnEmailOnlyWhenOneIsSent')]
    public function testTheReviewHintsPromiseAnEmailOnlyWhenOneIsSent(bool $requests, bool $consent, bool $emailed): void
    {
        setting('Reviews.requestsEnabled', $requests);
        setting('Reviews.requireMarketingConsent', $consent);
        $slug = (string) db_connect()->table('product_translations')->select('slug')->where(['product_id' => (new ReviewService())->reviewable($this->orderOfTwo())[0]['productId'], 'locale' => Locales::default()])->get()->getRow('slug');

        $body = (string) $this->get('p/' . $slug)->response()->getBody();

        $this->assertStringContainsString(esc(lang($emailed ? 'Reviews.section.emptyHint' : 'Reviews.section.emptyHintNoEmail')), $body);
        $this->assertStringNotContainsString(esc(lang($emailed ? 'Reviews.section.emptyHintNoEmail' : 'Reviews.section.emptyHint')), $body);
        $this->assertStringContainsString(esc(lang($emailed ? 'Reviews.section.howVerified' : 'Reviews.section.howVerifiedNoEmail')), $body);
        $this->assertStringNotContainsString(esc(lang($emailed ? 'Reviews.section.howVerifiedNoEmail' : 'Reviews.section.howVerified')), $body);
    }

    /**
     * @return iterable<string, array{bool, bool, bool}> requests on, marketing consent required, e-mail promised
     */
    public static function provideTheReviewHintsPromiseAnEmailOnlyWhenOneIsSent(): iterable
    {
        yield 'requests on, no consent needed' => [true, false, true];

        yield 'requests on, consent needed' => [true, true, false];

        yield 'requests off, no consent needed' => [false, false, false];

        yield 'requests off, consent needed' => [false, true, false];
    }

    public function testAPublishedReviewShowsItsPhotos(): void
    {
        $order   = $this->orderOfTwo();
        $service = new ReviewService();
        $line    = $service->reviewable($order)[0];
        $review  = $service->submit($order, (int) $line['item']->id, ['rating' => '5', 'body' => 'S fotkou od zákazníka.', 'name' => 'Jana N.']);
        db_connect()->table('review_photos')->insert(['review_id' => $review->id, 'path' => 'ab/ab12cd34', 'width' => 1200, 'height' => 900, 'has_webp' => 0, 'position' => 0]);
        $slug = (string) db_connect()->table('product_translations')->select('slug')->where(['product_id' => $line['productId'], 'locale' => Locales::default()])->get()->getRow('slug');

        // Pending: neither the review nor its photo is public
        $this->assertStringNotContainsString('media/reviews/ab/ab12cd34', (string) $this->get('p/' . $slug)->response()->getBody());

        $service->approve($review);
        $body = (string) $this->get('p/' . $slug)->response()->getBody();

        $this->assertStringContainsString('data-review-photos', $body);
        $this->assertStringContainsString('src="' . esc(base_url('media/reviews/ab/ab12cd34-320.jpg'), 'attr') . '"', $body);
        $this->assertStringContainsString('href="' . esc(base_url('media/reviews/ab/ab12cd34-1200.jpg'), 'attr') . '"', $body);
        $this->assertStringContainsString('data-lightbox="review-' . $review->id . '"', $body);
    }

    public function testAPendingReviewIsNotPublic(): void
    {
        $order   = $this->orderOfTwo();
        $service = new ReviewService();
        $line    = $service->reviewable($order)[0];
        $service->submit($order, (int) $line['item']->id, ['rating' => '1', 'body' => 'Nepublikovaná recenzia.', 'name' => 'X']);

        $result = $this->get('reviews/product/' . $line['productId'] . '?page=2');

        $result->assertOK();
        $result->assertDontSee('Nepublikovaná recenzia.');
        $this->assertSame([], model(ReviewModel::class, false)->approvedFor($line['productId'], 5));
    }

    public function testMoreReviewsOfAProductTheShopDoesNotShowAreNotFound(): void
    {
        $order   = $this->orderOfTwo();
        $service = new ReviewService();
        $line    = $service->reviewable($order)[0];
        $service->approve($service->submit($order, (int) $line['item']->id, ['rating' => '5', 'body' => 'Recenzia skrytého produktu.', 'name' => 'Jana N.']));

        $this->get('reviews/product/' . $line['productId'] . '?page=2')->assertOK();

        db_connect()->table('products')->where('id', $line['productId'])->update(['status' => 'draft']);

        $this->expectException(PageNotFoundException::class);
        $this->get('reviews/product/' . $line['productId'] . '?page=2');
    }

    public function testTheUnsubscribeLinkWithdrawsConsent(): void
    {
        $order = $this->orderOfTwo();
        (new CustomerService())->recordMarketingConsent((int) $order->customer_id, true);
        $url = $this->relativeUrl(SignedUrlServices::signedurl()->urlTo('reviews-unsubscribe', (int) $order->customer_id));

        $this->get($url)->assertSee(lang('Reviews.request.unsubscribeConfirm'));
        $this->postWithToken($url)->assertSee(lang('Reviews.request.unsubscribed'));

        $this->assertFalse(model(CustomerModel::class, false)->find($order->customer_id)->hasMarketingConsent());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function postWithToken(string $uri, array $data = []): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        // The security service reads the session token when it is created
        Services::resetSingle('security');

        return $this->withSession([$tokenName => $hash])->post($uri, [...$data, $tokenName => $hash]);
    }
}
