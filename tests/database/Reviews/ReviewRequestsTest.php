<?php

declare(strict_types=1);

namespace Tests\Database\Reviews;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Reviews\Config\Reviews;
use IgniterShop\Reviews\Libraries\ReviewRequestMailer;
use IgniterShop\Reviews\Services\ReviewRequests;
use IgniterShop\Reviews\Services\ReviewService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Tests\Support\Reviews\ReviewFixtures;

/**
 * @internal
 */
final class ReviewRequestsTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReviewFixtures;
    use SignsUrls;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useSigningKey();
    }

    protected function tearDown(): void
    {
        $this->restoreSigningKey();
        Services::resetSingle('email');

        parent::tearDown();
    }

    public function testAsksSentOrdersOfConsentingCustomersInTheWindow(): void
    {
        $due       = $this->consenting($this->orderOfTwo());
        $tooEarly  = $this->consenting($this->orderOfTwo());
        $tooOld    = $this->consenting($this->orderOfTwo());
        $noConsent = $this->orderOfTwo();
        $notSent   = $this->consenting($this->orderOfTwo(Status::Processing));

        $this->sentDaysAgo($due, 8);
        $this->sentDaysAgo($tooEarly, 2);
        $this->sentDaysAgo($tooOld, 90);
        $this->sentDaysAgo($noConsent, 8);
        $this->sentDaysAgo($notSent, 8);

        $this->assertSame([(int) $due->id], (new ReviewRequests())->candidates());

        $config                          = Reviews::current();
        $config->requireMarketingConsent = false;
        $this->assertEqualsCanonicalizing([(int) $due->id, (int) $noConsent->id], (new ReviewRequests($config))->candidates());
    }

    public function testAnOrderIsAskedOnlyOnce(): void
    {
        $order    = $this->consenting($this->orderOfTwo());
        $requests = new ReviewRequests();
        $this->sentDaysAgo($order, 8);

        $this->assertTrue($requests->claim((int) $order->id));
        $this->assertFalse($requests->claim((int) $order->id));
        $this->assertSame([], $requests->candidates());
    }

    public function testTheEmailLinksToTheReviewPageAndToUnsubscribe(): void
    {
        $order = $this->consenting($this->orderOfTwo());
        $mock  = new MockEmail(config(Email::class));
        Services::injectMock('email', $mock);

        $this->assertTrue((new ReviewRequestMailer())->send((int) $order->id));

        $this->assertSame([$order->email], $mock->archive['recipients']);
        $this->assertSame(lang('Reviews.request.subject', [$order->number]), $mock->archive['subject']);
        $body = (string) $mock->archive['body'];
        $this->assertStringContainsString(esc(url_to('review-order', $order->public_id), 'attr'), $body);
        $this->assertStringContainsString('data-review-unsubscribe', $body);
        $this->assertStringContainsString('data-mail-brand', $body);
    }

    public function testNothingIsSentWithoutConsentOrWhenEverythingIsReviewed(): void
    {
        $order  = $this->orderOfTwo();
        $mailer = new ReviewRequestMailer();
        Services::injectMock('email', new MockEmail(config(Email::class)));

        $this->assertFalse($mailer->send((int) $order->id));

        $this->consenting($order);
        $service = new ReviewService();

        foreach ($service->reviewable($order) as $line) {
            $service->submit($order, (int) $line['item']->id, ['rating' => '5', 'body' => 'Výborná kvalita.', 'name' => 'Jana N.']);
        }

        $this->assertFalse($mailer->send((int) $order->id));
    }

    public function testTheCommandDoesNothingWhileOff(): void
    {
        $order = $this->consenting($this->orderOfTwo());
        $this->sentDaysAgo($order, 8);

        command('reviews:request');

        $this->dontSeeInDatabase('review_requests', ['order_id' => $order->id]);
    }

    private function consenting(Order $order): Order
    {
        (new CustomerService())->recordMarketingConsent((int) $order->customer_id, true);

        return $order;
    }
}
