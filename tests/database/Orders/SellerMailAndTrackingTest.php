<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Jobs\SellerMailJob;
use IgniterShop\Orders\Libraries\LowStockAlert;
use IgniterShop\Orders\Libraries\OrderMailer;
use IgniterShop\Orders\Libraries\SellerMailer;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Orders\Services\Tracking;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * @internal
 */
final class SellerMailAndTrackingTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReturnsFixtures;
    use SignsUrls;

    private MockEmail $email;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useSigningKey();

        $this->email = new MockEmail(config(Email::class));
        Services::injectMock('email', $this->email);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('email');
        $this->setSellerEmail(null);
        $this->restoreSigningKey();

        parent::tearDown();
    }

    public function testNoSellerMailWithoutASellerEmail(): void
    {
        $this->placeOrder([$this->makeVariant('A-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 3]) => 2]);

        $this->assertSame([], $this->queuedJobs(SellerMailer::JOB));
    }

    public function testANewOrderIsMailedToTheSeller(): void
    {
        $this->setSellerEmail('seller@example.com');
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 2]);

        $jobs = $this->queuedJobs(SellerMailer::JOB);
        $this->assertCount(1, $jobs);
        $this->assertSame(['order_id' => $order->id, 'mail' => SellerMailer::NEW_ORDER, 'variants' => []], $jobs[0]);

        $config                = config(Mail::class);
        $config->emailHelpLine = true;

        try {
            (new SellerMailJob($jobs[0]))->process();
        } finally {
            $config->emailHelpLine = false;
        }

        $this->assertStringNotContainsString('data-mail-help', (string) ($this->email->archive['body'] ?? ''), 'staff e-mails get no customer extras');
        $this->assertSame(['seller@example.com'], $this->email->archive['recipients'] ?? null);
        $this->assertSame(lang('Orders.sellerMail.new-order.subject', [$order->number]), $this->email->archive['subject'] ?? null);
        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString('2 × Produkt A-1', html_entity_decode($body));
        $this->assertStringContainsString('admin/orders/' . $order->id, html_entity_decode($body));
    }

    public function testLowStockIsReportedOnceWhenTheThresholdIsCrossed(): void
    {
        $this->setSellerEmail('seller@example.com');
        $tracked   = $this->makeVariant('A-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $untracked = $this->makeVariant('B-1', 1000, ['track_stock' => 0, 'stock_on_hand' => 0]);

        // 5 → 3: still above the threshold of 2.
        $this->placeOrder([$tracked => 2, $untracked => 1]);
        $this->assertSame([], $this->lowStockJobs());

        // 3 → 2: crosses it.
        $order = $this->placeOrder([$tracked => 1]);
        $jobs  = $this->lowStockJobs();
        $this->assertCount(1, $jobs);
        $this->assertSame([['sku' => 'A-1', 'name' => 'Produkt A-1', 'stock' => 2]], $jobs[0]['variants']);

        // 2 → 1: already low, nothing more.
        $this->placeOrder([$tracked => 1]);
        $this->assertCount(1, $this->lowStockJobs());

        // Restocked above the threshold, then crossing again reports again.
        db_connect()->table('product_variants')->where('id', $tracked)->update(['stock_on_hand' => 10]);
        $this->placeOrder([$tracked => 8]);
        $this->assertCount(2, $this->lowStockJobs());

        (new SellerMailJob($jobs[0]))->process();
        $this->assertSame(lang('Orders.sellerMail.low-stock.subject', [$order->number]), $this->email->archive['subject'] ?? null);
        $this->assertStringContainsString(lang('Orders.sellerMail.low-stock.left', [2]), (string) ($this->email->archive['body'] ?? ''));
    }

    public function testLowStockAlertWithItsOwnThreshold(): void
    {
        $variant = $this->makeVariant('A-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 10]);
        $order   = $this->placeOrder([$variant => 4]);

        $this->assertSame([], (new LowStockAlert(null, 5))->crossedBy($order));
        $this->assertSame([['sku' => 'A-1', 'name' => 'Produkt A-1', 'stock' => 6]], (new LowStockAlert(null, 6))->crossedBy($order));
    }

    public function testTrackingFromTheShippingMethodTemplateInTheShippedMail(): void
    {
        $config = json_encode(['countries' => ['SK'], 'tracking_url' => 'https://tracking.example.com/?id={number}'], JSON_THROW_ON_ERROR);
        db_connect()->table('shipping_methods')->where('code', 'courier')->update(['config' => $config]);

        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $order = (new OrderStatus())->change($order, Status::Processing);
        $order = (new Tracking())->save($order, 'PKG 123/4');

        $this->assertSame('PKG 123/4', $order->tracking_number);
        $this->assertSame('https://tracking.example.com/?id=PKG%20123%2F4', $order->tracking_url);

        $order = (new OrderStatus())->change($order, Status::Shipped);
        (new OrderMailer())->send($order->id, OrderMailer::SHIPPED);

        $body = html_entity_decode((string) ($this->email->archive['body'] ?? ''));
        $this->assertStringContainsString('PKG 123/4', $body);
        $this->assertStringContainsString('https://tracking.example.com/?id=PKG%20123%2F4', $body);
    }

    public function testTrackingIsValidated(): void
    {
        $order    = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $tracking = new Tracking();

        foreach ([['<script>', null, 'tracking_number'], ['123', 'http://insecure.example.com', 'tracking_url'], ['123', 'javascript:alert(1)', 'tracking_url']] as [$number, $url, $field]) {
            try {
                $tracking->save($order, $number, $url);
                $this->fail('Expected a refusal for ' . $field);
            } catch (OrderException $e) {
                $this->assertArrayHasKey($field, $e->getErrors());
            }
        }

        $order = $tracking->save($order, '123', 'https://carrier.example.com/t/123');
        $this->assertSame('https://carrier.example.com/t/123', $order->tracking_url);

        $order = $tracking->save($order, '');
        $this->assertNull($order->tracking_number);
        $this->assertNull($order->tracking_url);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lowStockJobs(): array
    {
        return array_values(array_filter($this->queuedJobs(SellerMailer::JOB), static fn (array $data): bool => $data['mail'] === SellerMailer::LOW_STOCK));
    }
}
