<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Jobs\OrderMailJob;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Libraries\OrderMailer;
use IgniterShop\Orders\Libraries\PaymentRedirect;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Michalsn\CodeIgniterSignedUrl\Config\Services as SignedUrlServices;

/**
 * Signed order links expire after Orders::$linkLifetimeDays; an expired
 * one offers a new link, e-mailed to the order's own address.
 *
 * @internal
 */
final class OrderLinkExpiryTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;
    use OrderFixtures;
    use SignsUrls;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->seedShop();
        $this->withCartCookie(null);
        $this->useSigningKey();

        // A fresh rate limit for every test
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        auth()->logout();
        $this->restoreSigningKey();
        Services::resetSingle('cache');
        Services::resetSingle('throttler');
        Services::resetSingle('email');

        parent::tearDown();
    }

    public function testAFreshLinkExpiresAfterTheDefaultLifetimeAndOpensTheOrder(): void
    {
        $order = $this->order();
        $url   = (new OrderLinks())->signedUrl($order);

        $this->assertSame(90, config(OrdersConfig::class)->linkLifetimeDays);
        $this->assertSame(Time::now()->addDays(90)->getTimestamp(), $this->expiresOf($url));

        Time::setTestNow(Time::now()->addDays(89));
        $result = $this->get($this->relativeUrl($url));

        $result->assertOK();
        $result->assertSee(lang('Orders.shop.title', [$order->number]));
    }

    public function testAnExpiredLinkShowsTheExpiredPageAndNothingOfTheOrder(): void
    {
        $order = $this->order();
        $url   = $this->relativeUrl((new OrderLinks())->signedUrl($order));

        Time::setTestNow(Time::now()->addDays(91));
        $result = $this->get($url);

        $result->assertStatus(410);
        $result->assertSee(lang('Orders.link.title'));
        $result->assertSee(lang('Orders.link.formTitle'));
        $result->assertDontSee($order->number);
        $result->assertDontSee('Produkt A-');
        $result->assertDontSee(lang('Orders.link.signIn'));
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('action="' . url_to('order-link-request', $order->public_id) . '"', html_entity_decode((string) $result->response()->getBody()));
    }

    public function testAnExpiredLinkOfAnAccountOrderOffersSignIn(): void
    {
        $user  = $this->makeUser();
        $order = $this->order('jana@example.com', (int) $user->id);
        $url   = $this->relativeUrl((new OrderLinks())->signedUrl($order));

        Time::setTestNow(Time::now()->addDays(91));
        $result = $this->get($url);

        $result->assertStatus(410);
        $result->assertSee(lang('Orders.link.signIn'));
        $this->assertSame(url_to('order-show', $order->public_id), session()->getTempdata('beforeLoginUrl'));
    }

    public function testATamperedExpiredLinkIsStillNotFound(): void
    {
        $order = $this->order();
        $url   = $this->relativeUrl((new OrderLinks())->signedUrl($order));

        Time::setTestNow(Time::now()->addDays(91));

        $this->assertNotFound(preg_replace('/expires=(\d+)/', 'expires=' . (time() + 999_999), $url) ?? '');
        $this->assertNotFound(str_replace($order->public_id, $this->order('other@example.com')->public_id, $url));
    }

    public function testTheLifetimeIsReadFromTheSettingsWhenTheLinkIsMade(): void
    {
        $order = $this->order();
        service('settings')->set('Orders.linkLifetimeDays', 2);

        $url = (new OrderLinks())->signedUrl($order);
        $this->assertSame(Time::now()->addDays(2)->getTimestamp(), $this->expiresOf($url));

        Time::setTestNow(Time::now()->addDays(3));
        $this->get($this->relativeUrl($url))->assertStatus(410);
    }

    public function testWithoutALifetimeLinksNeverExpire(): void
    {
        $order = $this->order();

        foreach ([null, 0] as $off) {
            service('settings')->set('Orders.linkLifetimeDays', $off);
            $url = (new OrderLinks())->signedUrl($order);

            $this->assertStringNotContainsString('expires=', $url);
            Time::setTestNow(Time::now()->addYears(5));
            $this->get($this->relativeUrl($url))->assertOK();
            Time::setTestNow();
        }
    }

    public function testALinkWithoutExpiryOnlyWorksWhileLinksNeverExpire(): void
    {
        $order = $this->order();
        // As links were signed before they expired.
        $url = $this->relativeUrl(SignedUrlServices::signedurl()->setExpiration(null)->urlTo('order-show', $order->public_id));
        $this->assertStringNotContainsString('expires=', $url);

        $this->get($url)->assertStatus(410);

        service('settings')->set('Orders.linkLifetimeDays', null);
        $this->get($url)->assertOK();
    }

    public function testAnExpiredPayFormShowsTheExpiredPage(): void
    {
        $order = $this->order();
        $url   = $this->relativeUrl(PaymentRedirect::payUrl($order));

        Time::setTestNow(Time::now()->addDays(91));

        $this->postForm($url)->assertStatus(410);
    }

    public function testAMatchingAddressGetsANewLinkAtTheOrdersAddress(): void
    {
        $order = $this->order('Jana@Example.com');

        $result = $this->postForm('orders/' . $order->public_id . '/link', ['email' => ' jana@example.COM ']);

        $result->assertOK();
        $result->assertSee(lang('Orders.link.sent'));
        $this->assertSame([['order_id' => $order->id, 'mail' => OrderMailer::LINK]], $this->queuedLinkMails());

        // The worker sends it to the order's address, with a fresh link.
        $email = new MockEmail(config(Email::class));
        Services::injectMock('email', $email);
        (new OrderMailJob(['order_id' => $order->id, 'mail' => OrderMailer::LINK]))->process();

        $this->assertSame([$order->email], $email->archive['recipients'] ?? null);
        $this->assertSame(lang('Orders.mail.link.subject', [$order->number]), $email->archive['subject'] ?? null);
        $body = html_entity_decode((string) ($email->archive['body'] ?? ''));
        $this->assertStringContainsString('orders/' . $order->public_id . '?expires=' . Time::now()->addDays(90)->getTimestamp(), $body);
    }

    public function testAnotherAddressOrAnUnknownOrderGetsTheSameAnswerAndNoMail(): void
    {
        $order = $this->order();

        $mismatch = $this->postForm('orders/' . $order->public_id . '/link', ['email' => 'attacker@example.com']);
        $unknown  = $this->postForm('orders/01ARZ3NDEKTSV4RRFFQ69G5FAV/link', ['email' => 'jana@example.com']);

        foreach ([$mismatch, $unknown] as $result) {
            $result->assertOK();
            $result->assertSee(lang('Orders.link.sent'));
            $result->assertDontSee($order->number);
        }

        $this->assertSame([], $this->queuedLinkMails());
    }

    public function testAnInvalidAddressIsRefused(): void
    {
        $order = $this->order();

        $result = $this->postForm('orders/' . $order->public_id . '/link', ['email' => 'not-an-address']);

        $result->assertOK();
        $result->assertDontSee(lang('Orders.link.sent'));
        $this->assertStringContainsString('id="order-link-email-error"', (string) $result->response()->getBody());
        $this->assertSame([], $this->queuedLinkMails());
    }

    public function testNewLinksAreThrottledPerOrder(): void
    {
        $order = $this->order();

        $this->postForm('orders/' . $order->public_id . '/link', ['email' => 'jana@example.com'])->assertSee(lang('Orders.link.sent'));
        // Within the cooldown: the same answer, but no second mail.
        $this->postForm('orders/' . $order->public_id . '/link', ['email' => 'jana@example.com'])->assertSee(lang('Orders.link.sent'));

        $this->assertCount(1, $this->queuedLinkMails());
    }

    public function testRequestsAreThrottledPerClient(): void
    {
        $order = $this->order();
        $limit = config(OrdersConfig::class)->linkResendsPerHour;

        for ($i = 0; $i < $limit; $i++) {
            $this->postForm('orders/' . $order->public_id . '/link', ['email' => 'guess' . $i . '@example.com'])->assertSee(lang('Orders.link.sent'));
        }

        $result = $this->postForm('orders/' . $order->public_id . '/link', ['email' => 'jana@example.com']);

        $result->assertSee(lang('Orders.link.tooMany'));
        $result->assertDontSee(lang('Orders.link.sent'));
        $this->assertSame([], $this->queuedLinkMails());
    }

    private function order(string $email = 'jana@example.com', ?int $userId = null): Order
    {
        return $this->placeOrder([$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1], ['email' => $email, 'userId' => $userId]);
    }

    private function expiresOf(string $url): int
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return (int) ($query['expires'] ?? 0);
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function queuedLinkMails(): array
    {
        $mails = [];

        foreach (db_connect()->table('queue_jobs')->where('queue', 'emails')->orderBy('id')->get()->getResultArray() as $row) {
            $payload = json_decode((string) $row['payload'], true);

            if (is_array($payload) && ($payload['job'] ?? null) === OrderMailer::JOB && ($payload['data']['mail'] ?? null) === OrderMailer::LINK) {
                $mails[] = (array) $payload['data'];
            }
        }

        return $mails;
    }

    /**
     * Posts a form with the CSRF token it would carry.
     *
     * @param array<string, mixed> $data
     */
    private function postForm(string $uri, array $data = []): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        // The security service reads the session token when it is created.
        Services::resetSingle('security');

        $response = $this->withSession([...$this->session, $tokenName => $hash])->post($uri, [...$data, $tokenName => $hash]);
        $this->withSession();

        return $response;
    }

    private function assertNotFound(string $path): void
    {
        try {
            $status = $this->get($path)->response()->getStatusCode();
        } catch (PageNotFoundException) {
            $status = 404; // the 404 page
        }

        $this->assertSame(404, $status, $path);
    }
}
