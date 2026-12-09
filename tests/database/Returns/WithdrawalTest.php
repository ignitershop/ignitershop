<?php

declare(strict_types=1);

namespace Tests\Database\Returns;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Enums\WithdrawalStatus;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Jobs\ReturnsMailJob;
use IgniterShop\Returns\Libraries\IbanCipher;
use IgniterShop\Returns\Libraries\ReturnsMailer;
use IgniterShop\Returns\Libraries\WithdrawalRefund;
use IgniterShop\Returns\Libraries\WithdrawalWindow;
use IgniterShop\Returns\Services\WithdrawalService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\SampleIban;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * @internal
 */
final class WithdrawalTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use ReturnsFixtures;

    private MockEmail $email;
    private string $iban;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useEncryptionKey();

        $this->email = new MockEmail(config(Email::class));
        $this->iban  = SampleIban::generate();
        Services::injectMock('email', $this->email);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('email');
        $this->setSellerEmail(null);
        $this->restoreEncryptionKey();

        parent::tearDown();
    }

    public function testMadeToMeasureIsSnapshotAtPlacement(): void
    {
        $custom = $this->makeVariant('MTM-1', 5000);
        $plain  = $this->makeVariant('STD-1', 1000);
        $this->makeMadeToMeasure($custom);

        $order = $this->placeOrder([$custom => 1, $plain => 1]);

        $flags = [];

        foreach (model(OrderItemModel::class, false)->forOrder($order->id) as $item) {
            $flags[$item->sku] = $item->is_made_to_measure;
        }

        $this->assertSame(['MTM-1' => true, 'STD-1' => false], $flags);

        // A later change of the product flag does not alter the order.
        db_connect()->table('products')->update(['is_made_to_measure' => 0]);
        $this->assertTrue((new WithdrawalWindow())->hasMadeToMeasure($order));
    }

    public function testNotShippedYetIsOpenWithoutADeadline(): void
    {
        $order  = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $window = new WithdrawalWindow();

        $this->assertNull($window->deadline($order));
        $this->assertTrue($window->isOpen($order));
        $this->assertTrue($window->canWithdraw($order));
    }

    public function testOpenWithinFourteenDaysOfShipping(): void
    {
        $order  = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Shipped, 13);
        $window = new WithdrawalWindow();

        $this->assertTrue($window->isOpen($order));
        $this->assertInstanceOf(Time::class, $window->deadline($order));
    }

    public function testTheShippedDateGetsTheDeliveryBuffer(): void
    {
        $order  = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Shipped, 17);
        $window = new WithdrawalWindow();

        $this->assertTrue($window->isOpen($order));
        $this->assertSame(
            WithdrawalWindow::deadlineFrom(Time::now()->subDays(17)->addDays(5), 14)->format('Y-m-d'),
            $window->deadline($order)?->format('Y-m-d'),
        );
    }

    public function testTheCompletedDateGetsNoBuffer(): void
    {
        $order = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Completed, 25);

        $this->assertFalse((new WithdrawalWindow())->isOpen($order));
    }

    public function testClosedAfterTheDeadline(): void
    {
        $order  = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Shipped, 30);
        $window = new WithdrawalWindow();

        $this->assertFalse($window->isOpen($order));
        $this->assertFalse($window->canWithdraw($order));

        $this->expectException(ReturnsException::class);
        (new WithdrawalService())->submit($order, [$this->firstItemId($order->id) => 1], null, null, true, '203.0.113.7', Locales::default());
    }

    public function testTheCompletedDateWinsOverTheShippedDate(): void
    {
        $order = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Completed);
        $this->dateHistory($order, Status::Shipped, Time::now()->subDays(40));
        $this->dateHistory($order, Status::Completed, Time::now()->subDays(3));

        $this->assertTrue((new WithdrawalWindow())->isOpen($order));
    }

    public function testACancelledOrderCannotBeWithdrawnFrom(): void
    {
        $order = $this->moveOrderTo($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Status::Cancelled);

        $this->assertFalse((new WithdrawalWindow())->isOpen($order));
    }

    public function testSubmitStoresTheWithdrawalAndQueuesTheMails(): void
    {
        $this->setSellerEmail('seller@example.com');
        $variant = $this->makeVariant('A-1', 1000);
        $order   = $this->placeOrder([$variant => 2]);
        $order   = (new OrderStatus())->markPaid($order);

        $withdrawal = (new WithdrawalService())->submit($order, [$this->firstItemId($order->id) => 1], ' Too small ', $this->iban, true, '203.0.113.7', Locales::default());

        $this->assertSame(WithdrawalStatus::Received, $withdrawal->status());
        $this->assertSame('Too small', $withdrawal->reason);
        $this->assertSame('Jana Nováková', $withdrawal->name);
        $this->assertSame('203.0.113.7', $withdrawal->ip_address);
        $this->assertCount(1, $withdrawal->items);
        $this->assertSame('A-1', $withdrawal->items[0]['sku']);
        $this->assertSame(1, $withdrawal->items[0]['quantity']);
        $this->assertSame(1000, $withdrawal->itemsTotal());

        $mails = array_map(static fn (array $data): string => $data['kind'] . '/' . $data['mail'], $this->queuedJobs(ReturnsMailer::JOB));
        $this->assertSame(['withdrawal/received', 'withdrawal/seller'], $mails);
    }

    public function testTheIbanIsEncryptedAtRest(): void
    {
        $order      = (new OrderStatus())->markPaid($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]));
        $withdrawal = (new WithdrawalService())->submit($order, [$this->firstItemId($order->id) => 1], null, $this->iban, true, null, Locales::default());

        $stored = (string) $this->grabFromDatabase('withdrawals', 'iban_encrypted', ['id' => $withdrawal->id]);

        $this->assertNotSame('', $stored);
        $this->assertStringNotContainsString(substr($this->iban, 0, 4), $stored);
        $this->assertStringNotContainsString(substr(str_replace(' ', '', $this->iban), -4), $stored);
        $this->assertSame($this->iban, (new IbanCipher())->decrypt($stored));
    }

    public function testAPaidOrderNeedsAValidIban(): void
    {
        $order  = (new OrderStatus())->markPaid($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]));
        $itemId = $this->firstItemId($order->id);

        foreach ([[null, 'ibanRequired'], [SampleIban::invalid($this->iban), 'iban']] as [$iban, $error]) {
            try {
                (new WithdrawalService())->submit($order, [$itemId => 1], null, $iban, true, null, Locales::default());
                $this->fail('Expected a refused IBAN');
            } catch (ReturnsException $e) {
                $this->assertSame(['iban' => lang('Returns.errors.' . $error)], $e->getErrors());
            }
        }
    }

    public function testAnUnpaidOrderNeedsNoIban(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        $withdrawal = (new WithdrawalService())->submit($order, [$this->firstItemId($order->id) => 1], null, null, true, null, Locales::default());

        $this->assertNull($withdrawal->iban_encrypted);
    }

    public function testMadeToMeasureItemsAreRefused(): void
    {
        $custom = $this->makeVariant('MTM-1', 5000);
        $this->makeMadeToMeasure($custom);
        $plain = $this->makeVariant('STD-1', 1000);
        $order = $this->placeOrder([$custom => 1, $plain => 1]);

        $eligible = array_map(static fn (array $line): string => $line['item']->sku, (new WithdrawalWindow())->eligibleItems($order));
        $this->assertSame(['STD-1'], $eligible);

        $customItem = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id, 'sku' => 'MTM-1']);

        try {
            (new WithdrawalService())->submit($order, [$customItem => 1], null, null, true, null, Locales::default());
            $this->fail('Expected the made-to-measure item to be refused');
        } catch (ReturnsException $e) {
            $this->assertArrayHasKey('items', $e->getErrors());
        }

        $this->dontSeeInDatabase('withdrawals', ['order_id' => $order->id]);
    }

    public function testQuantitiesAndConfirmationAreChecked(): void
    {
        $order   = $this->placeOrder([$this->makeVariant('A-1', 1000) => 2]);
        $itemId  = $this->firstItemId($order->id);
        $service = new WithdrawalService();

        foreach ([
            [[$itemId => 3], true, 'items'],
            [[$itemId => 0], true, 'items'],
            [[], true, 'items'],
            [[$itemId => 1], false, 'confirm'],
        ] as [$quantities, $confirmed, $field]) {
            try {
                $service->submit($order, $quantities, null, null, $confirmed, null, Locales::default());
                $this->fail('Expected a refusal for ' . $field);
            } catch (ReturnsException $e) {
                $this->assertArrayHasKey($field, $e->getErrors());
            }
        }

        // Withdrawn pieces cannot be withdrawn twice; a rejected withdrawal frees them.
        $first = $service->submit($order, [$itemId => 2], null, null, true, null, Locales::default());
        $this->assertFalse((new WithdrawalWindow())->canWithdraw($order));

        $service->changeStatus($first, WithdrawalStatus::Rejected, 'Not returned');
        $this->assertTrue((new WithdrawalWindow())->canWithdraw($order));
    }

    public function testTheConfirmationMailHasTheContentWithDateAndTime(): void
    {
        $order      = (new OrderStatus())->markPaid($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]));
        $withdrawal = (new WithdrawalService())->submit($order, [$this->firstItemId($order->id) => 1], 'Wrong colour', $this->iban, true, null, Locales::default());

        (new ReturnsMailJob(['kind' => 'withdrawal', 'id' => $withdrawal->id, 'mail' => 'received']))->process();

        $this->assertSame([$order->email], $this->email->archive['recipients'] ?? null);
        $this->assertSame(lang('Returns.mail.withdrawal.received.subject', [$order->number]), $this->email->archive['subject'] ?? null);

        $body = html_entity_decode((string) ($this->email->archive['body'] ?? ''));
        $this->assertStringContainsString($withdrawal->submitted_at->toLocalizedString(lang('App.formats.date')), $body);
        $this->assertStringContainsString($withdrawal->submitted_at->toLocalizedString(lang('App.formats.timeSeconds')), $body);
        $this->assertStringContainsString('1 × Produkt A-1', $body);
        $this->assertStringContainsString('Wrong colour', $body);
        $this->assertStringContainsString(IbanCipher::mask($this->iban), $body);
        $this->assertStringNotContainsString(substr($this->iban, 5, 9), $body);
    }

    public function testTheCustomersMailShowsTheShopNameAndTheSellersTheCompany(): void
    {
        service('settings')->set('Shop.name', 'Demo Shop');
        service('settings')->set('Seller.companyName', 'Jan Demo - DEMO');
        $this->setSellerEmail('seller@example.com');

        try {
            $order      = (new OrderStatus())->markPaid($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]));
            $withdrawal = (new WithdrawalService())->submit($order, [$this->firstItemId($order->id) => 1], 'Wrong colour', $this->iban, true, null, Locales::default());

            (new ReturnsMailJob(['kind' => 'withdrawal', 'id' => $withdrawal->id, 'mail' => 'received']))->process();
            $customer = (string) $this->email->archive['body'];

            (new ReturnsMailJob(['kind' => 'withdrawal', 'id' => $withdrawal->id, 'mail' => 'seller']))->process();
            $seller = (string) $this->email->archive['body'];

            $access = (new ReturnsMailer())->renderAccess('withdrawal', $order);
        } finally {
            service('settings')->forget('Seller.companyName');
            service('settings')->forget('Shop.name');
        }

        $this->assertStringContainsString('data-mail-brand>Demo Shop</td>', $customer);
        $this->assertStringContainsString('data-mail-brand>Demo Shop</td>', $access);
        $this->assertStringNotContainsString('data-mail-brand>Jan Demo', $customer);
        $this->assertStringContainsString('data-mail-brand>Jan Demo - DEMO</td>', $seller);
    }

    public function testStatusChangesFollowTheWorkflowAndMailTheCustomer(): void
    {
        $order      = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $withdrawal = (new WithdrawalService())->submit($order, [$this->firstItemId($order->id) => 1], null, null, true, null, Locales::second());
        $service    = new WithdrawalService();

        try {
            $service->changeStatus($withdrawal, WithdrawalStatus::Refunded);
            $this->fail('Expected the transition to be refused');
        } catch (ReturnsException $e) {
            $this->assertArrayHasKey('status', $e->getErrors());
        }

        try {
            $service->changeStatus($withdrawal, WithdrawalStatus::Rejected);
            $this->fail('Expected a rejection without a note to be refused');
        } catch (ReturnsException $e) {
            $this->assertArrayHasKey('resolution', $e->getErrors());
        }

        $withdrawal = $service->changeStatus($withdrawal, WithdrawalStatus::GoodsReceived);
        $withdrawal = $service->changeStatus($withdrawal, WithdrawalStatus::Refunded, 'Sent to your account');

        $this->assertSame(WithdrawalStatus::Refunded, $withdrawal->status());
        $this->assertSame('Sent to your account', $withdrawal->resolution);

        $mails = array_map(static fn (array $data): string => (string) $data['mail'], $this->queuedJobs(ReturnsMailer::JOB));
        $this->assertSame(['received', 'status', 'status'], $mails);

        (new ReturnsMailer())->send('withdrawal', $withdrawal->id, 'status');
        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString(lang('Returns.mail.withdrawal.status.refunded', [], Locales::second()), $body);
        $this->assertStringContainsString('Sent to your account', $body);
    }

    public function testTheSellerMailIsSkippedWithoutASellerEmail(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        (new WithdrawalService())->submit($order, [$this->firstItemId($order->id) => 1], null, null, true, null, Locales::default());

        $mails = array_map(static fn (array $data): string => (string) $data['mail'], $this->queuedJobs(ReturnsMailer::JOB));
        $this->assertSame(['received'], $mails);
    }

    public function testAWithdrawalFromTheWholeOrderRefundsTheDeliveryCost(): void
    {
        $a     = $this->makeVariant('A-1', 1000);
        $b     = $this->makeVariant('B-1', 500);
        $order = $this->placeOrder([$a => 2, $b => 1]);
        $this->assertGreaterThan(0, $order->shipping_gross);
        $ids     = $this->itemIds($order->id);
        $service = new WithdrawalService();
        $refund  = new WithdrawalRefund();

        $whole = $service->submit($order, [$ids['A-1'] => 2, $ids['B-1'] => 1], null, null, true, null, Locales::default());
        $this->assertSame(['items' => 2500, 'shipping' => $order->shipping_gross, 'total' => 2500 + $order->shipping_gross], $refund->amounts($whole, $order));

        // The customer's confirmation shows it as its own line.
        (new ReturnsMailJob(['kind' => 'withdrawal', 'id' => $whole->id, 'mail' => 'received']))->process();
        $body = html_entity_decode((string) ($this->email->archive['body'] ?? ''));
        $this->assertStringContainsString('data-shipping-refund', $body);
        $this->assertStringContainsString(lang('Returns.fields.shippingRefund') . ' (' . $order->shipping_method_name . ')', $body);
        $this->assertStringContainsString(format_money(2500 + $order->shipping_gross), $body);

        // Switched off by config.
        $config                                 = new ReturnsConfig();
        $config->refundShippingOnFullWithdrawal = false;
        $this->assertSame(0, (new WithdrawalRefund($config))->amounts($whole, $order)['shipping']);
    }

    public function testAPartialWithdrawalRefundsNoDeliveryUntilTheRestFollows(): void
    {
        $order   = $this->placeOrder([$this->makeVariant('A-1', 1000) => 2, $this->makeVariant('B-1', 500) => 1]);
        $ids     = $this->itemIds($order->id);
        $service = new WithdrawalService();
        $refund  = new WithdrawalRefund();

        $first = $service->submit($order, [$ids['A-1'] => 1], null, null, true, null, Locales::default());
        $this->assertSame(['items' => 1000, 'shipping' => 0, 'total' => 1000], $refund->amounts($first, $order));

        (new ReturnsMailJob(['kind' => 'withdrawal', 'id' => $first->id, 'mail' => 'received']))->process();
        $this->assertStringNotContainsString('data-shipping-refund', (string) ($this->email->archive['body'] ?? ''));

        // The withdrawal that completes the order carries the delivery cost, once.
        $second = $service->submit($order, [$ids['A-1'] => 1, $ids['B-1'] => 1], null, null, true, null, Locales::default());
        $this->assertSame($order->shipping_gross, $refund->amounts($second, $order)['shipping']);
        $this->assertFalse($refund->refundsShipping($first, $order));

        // A rejected earlier withdrawal does not count.
        $service->changeStatus($first, WithdrawalStatus::Rejected, 'Not returned');
        $this->assertSame(0, $refund->amounts($second, $order)['shipping']);
    }

    public function testAnOrderWithAMadeToMeasureLineIsNeverWithdrawnWhole(): void
    {
        $custom = $this->makeVariant('MTM-1', 5000);
        $this->makeMadeToMeasure($custom);
        $order = $this->placeOrder([$custom => 1, $this->makeVariant('A-1', 1000) => 1]);

        $withdrawal = (new WithdrawalService())->submit($order, [$this->itemIds($order->id)['A-1'] => 1], null, null, true, null, Locales::default());

        $this->assertSame(0, (new WithdrawalRefund())->amounts($withdrawal, $order)['shipping']);
    }

    /**
     * @return array<string, int> SKU => order item id
     */
    private function itemIds(int $orderId): array
    {
        $ids = [];

        foreach (model(OrderItemModel::class, false)->forOrder($orderId) as $item) {
            $ids[$item->sku] = $item->id;
        }

        return $ids;
    }

    private function firstItemId(int $orderId): int
    {
        return (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $orderId]);
    }
}
