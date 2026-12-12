<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Jobs\OrderMailJob;
use IgniterShop\Orders\Libraries\OrderMailer;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Payments\Config\Payments;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use RuntimeException;
use Tests\Support\Payments\FakePaymentQrProvider;
use Tests\Support\Settings\VatModeFixtures;

/**
 * @internal
 */
final class OrderMailerTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use SignsUrls;
    use VatModeFixtures;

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
        $this->restoreSigningKey();
        $this->forgetVatMode();

        parent::tearDown();
    }

    public function testConfirmationWithBankTransferDetails(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 2]);

        (new OrderMailJob(['order_id' => $order->id, 'mail' => 'confirmation']))->process();

        $this->assertSame([$order->email], $this->email->archive['recipients'] ?? null);
        $this->assertSame(lang('Orders.mail.confirmation.subject', [$order->number]), $this->email->archive['subject'] ?? null);

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString(lang('Orders.payment.details.reference'), $body);
        $this->assertStringContainsString($order->number, $body);
        $this->assertStringContainsString(config(Payments::class)->bankIban, $body);
        $this->assertStringContainsString('Produkt A-1', $body);
        $this->assertStringContainsString(format_money(2490), $body);
        $this->assertStringContainsString('orders/' . $order->public_id . '?expires=', html_entity_decode($body));
    }

    public function testTheIbanInTheConfirmationDoesNotWrap(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        (new OrderMailJob(['order_id' => $order->id, 'mail' => 'confirmation']))->process();

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertMatchesRegularExpression('/<strong style="white-space: nowrap;">' . preg_quote(config(Payments::class)->bankIban, '/') . '<\/strong>/', $body);
    }

    public function testTheBankTransferConfirmationEmbedsThePaymentQr(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('ext-gd is not loaded.');
        }

        config(Payments::class)->qrProviders = [FakePaymentQrProvider::class];
        $order                               = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);

        $attachments = $this->email->archive['attachments'] ?? [];
        $this->assertCount(1, $attachments);
        $this->assertSame('image/png', $attachments[0]['type']);
        $this->assertSame('inline', $attachments[0]['disposition']);
        $this->assertSame('related', $attachments[0]['multipart']);
        $this->assertStringStartsWith("\x89PNG", (string) base64_decode($attachments[0]['content'], true));

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString('src="cid:' . $attachments[0]['cid'] . '"', $body);
        $this->assertStringContainsString('alt="Fake payment QR label (' . Locales::default() . ')"', $body);
        $this->assertStringContainsString('Scan the fake payment QR (' . Locales::default() . ')', $body);

        // The next mail of the same worker does not carry the QR along.
        (new OrderMailer())->send($order->id, OrderMailer::LINK);
        $this->assertSame([], $this->email->archive['attachments'] ?? null);
    }

    public function testWithoutAProviderTheBankTransferConfirmationHasNoQr(): void
    {
        config(Payments::class)->qrProviders = [];
        $order                               = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString(config(Payments::class)->bankIban, $body);
        $this->assertStringNotContainsString('data-payment-qr', $body);
        $this->assertStringNotContainsString('cid:', $body);
        $this->assertSame([], $this->email->archive['attachments'] ?? null);
    }

    public function testConfirmationInEnglishWithoutBankDetailsForCashOnDelivery(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['locale' => Locales::second(), 'paymentMethodCode' => 'cash_on_delivery']);

        (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);

        $this->assertSame(lang('Orders.mail.confirmation.subject', [$order->number], Locales::second()), $this->email->archive['subject'] ?? null);
        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString(lang('Payments.cashOnDelivery.instructions', [], Locales::second()), $body);
        $this->assertStringNotContainsString(lang('Orders.payment.details.reference', [], Locales::second()), $body);
        $this->assertStringNotContainsString('cid:', $body);
        $this->assertSame([], $this->email->archive['attachments'] ?? null);
        $this->assertStringContainsString(format_money(1640, Locales::second()), $body);
        $this->assertSame(Locales::default(), service('language')->getLocale());
    }

    public function testTheConfirmationLabelsFreeShippingInsteadOfAZeroAmount(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->assertGreaterThan(0, (int) $order->shipping_gross);
        db_connect()->table('orders')->where('id', $order->id)->update(['shipping_gross' => 0]);

        (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString(lang('Orders.fields.free'), $body);
        $this->assertStringNotContainsString(format_money(0, Locales::default()), $body);
    }

    public function testTheConfirmationOfAVatPayerShowsTheVat(): void
    {
        $this->sellerIsVatPayer();
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);

        (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString(lang('Orders.fields.vat_included'), $body);
        $this->assertStringContainsString(format_money($order->total_vat, Locales::default()), $body);
        $this->assertStringNotContainsString(lang('Orders.notVatPayer'), $body);
    }

    public function testTheConfirmationOfANonVatPayerShowsTheNoteInsteadOfVat(): void
    {
        $this->sellerIsVatPayer(false);
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['locale' => Locales::second()]);

        // Sent after the seller became a VAT payer: the order decides.
        $this->sellerIsVatPayer();
        (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString(lang('Orders.notVatPayer', [], Locales::second()), $body);
        $this->assertStringNotContainsString(lang('Orders.fields.vat_included', [], Locales::second()), $body);
        $this->assertStringNotContainsString(lang('Cart.vatIncluded', [], Locales::second()), $body);
        $this->assertStringContainsString(format_money(1490, Locales::second()), $body);
    }

    public function testStatusMails(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $order = (new OrderStatus())->change($order, Status::Processing);
        $order = (new OrderStatus())->change($order, Status::Shipped);

        (new OrderMailer())->send($order->id, OrderMailer::SHIPPED);
        $this->assertSame(lang('Orders.mail.shipped.subject', [$order->number]), $this->email->archive['subject'] ?? null);

        $order = (new OrderStatus())->change($order, Status::Cancelled);
        (new OrderMailer())->send($order->id, OrderMailer::CANCELLED);
        $this->assertSame(lang('Orders.mail.cancelled.subject', [$order->number]), $this->email->archive['subject'] ?? null);
    }

    public function testAStatusMailForAStatusTheOrderHasLeftIsSkipped(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $order = (new OrderStatus())->change($order, Status::Processing);
        $order = (new OrderStatus())->change($order, Status::Shipped);

        // What a carrier sync does: the order went through processing to shipped before the queue ran
        (new OrderMailer())->send($order->id, OrderMailer::PROCESSING);
        $this->assertNull($this->email->archive);

        (new OrderMailer())->send($order->id, OrderMailer::SHIPPED);
        $this->assertNotNull($this->email->archive);
    }

    public function testALateProcessingOrShippedMailAfterACancellationIsSkipped(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $order = (new OrderStatus())->change($order, Status::Processing);
        $order = (new OrderStatus())->change($order, Status::Cancelled);

        foreach ([OrderMailer::PROCESSING, OrderMailer::SHIPPED] as $mail) {
            (new OrderMailer())->send($order->id, $mail);
            $this->assertNull($this->email->archive, $mail);
        }

        (new OrderMailer())->send($order->id, OrderMailer::CANCELLED);
        $this->assertNotNull($this->email->archive);
    }

    public function testAStatusWithoutATemplateInStatusMailsDoesNotBreakTheStatusChange(): void
    {
        $order  = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $config = config(OrdersConfig::class);
        $kept   = $config->statusMails;

        $config->statusMails = [...$kept, 'completed'];

        try {
            $order = (new OrderStatus())->change($order, Status::Processing);
            $order = (new OrderStatus())->change($order, Status::Shipped);
            $order = (new OrderStatus())->change($order, Status::Completed);
        } finally {
            $config->statusMails = $kept;
        }

        $this->assertSame(Status::Completed, $order->status());
        $this->assertSame(0, db_connect()->table('queue_jobs')->like('payload', '"completed"')->countAllResults());
    }

    public function testTheProcessingMailIsRenderedInTheOrdersLanguage(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['locale' => Locales::second()]);
        $order = (new OrderStatus())->change($order, Status::Processing);

        (new OrderMailer())->send($order->id, OrderMailer::PROCESSING);

        $this->assertSame(lang('Orders.mail.processing.subject', [$order->number], Locales::second()), $this->email->archive['subject'] ?? null);
        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString(lang('Orders.mail.processing.heading', [$order->number], Locales::second()), $body);
        $this->assertStringContainsString(lang('Orders.mail.processing.body', [], Locales::second()), $body);
        $this->assertStringNotContainsString('data-processing-timing', $body, 'the timing line is empty unless a shop sets it');
    }

    public function testTheDefaultBodiesDoNotInviteAReplyAsTheHelpLineDoes(): void
    {
        foreach (['en' => 'just reply', 'sk' => 'stačí odpovedať'] as $locale => $phrase) {
            foreach (['processing.body', 'cancelled.body', 'cancelled.bodyPaid'] as $key) {
                $this->assertStringNotContainsStringIgnoringCase($phrase, lang('Orders.mail.' . $key, [], $locale), $locale . ' ' . $key);
            }
        }
    }

    public function testWithTheHelpLineOnTheStatusMailsInviteAReplyOnlyOnce(): void
    {
        // A phrase both the help line and the removed body sentence contain
        $phrase = 'odpovedať na tento e-mail';

        foreach ([false, true] as $paid) {
            $order = $this->placeOrder([$this->makeVariant('A-' . (int) $paid, 1000) => 1], ['locale' => 'sk']);

            if ($paid) {
                $order = (new OrderStatus())->markPaid($order);
            }

            $order = (new OrderStatus())->change($order, Status::Processing);
            $this->assertSame(1, $this->replyInvitations(OrderMailer::PROCESSING, $order->id, $phrase), 'processing, paid: ' . (int) $paid);

            $order = (new OrderStatus())->change($order, Status::Cancelled);
            $this->assertSame(1, $this->replyInvitations(OrderMailer::CANCELLED, $order->id, $phrase), 'cancelled, paid: ' . (int) $paid);
        }
    }

    private function replyInvitations(string $mail, int $orderId, string $phrase): int
    {
        $config = config(Mail::class);
        $kept   = $config->emailHelpLine;

        $config->emailHelpLine = true;

        try {
            (new OrderMailer())->send($orderId, $mail);
        } finally {
            $config->emailHelpLine = $kept;
        }

        return substr_count(mb_strtolower((string) ($this->email->archive['body'] ?? '')), $phrase);
    }

    public function testTheProcessingMailIsOffByDefaultAndQueuedWhenListed(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $jobs  = static fn (): int => db_connect()->table('queue_jobs')->like('payload', 'processing')->countAllResults();

        (new OrderStatus())->change($order, Status::Processing);
        $this->assertSame(0, $jobs());

        $second = $this->placeOrder([$this->makeVariant('B-1', 1000) => 1]);
        $config = config(OrdersConfig::class);
        $kept   = $config->statusMails;

        $config->statusMails = [...$kept, 'processing'];

        try {
            (new OrderStatus())->change($second, Status::Processing);
        } finally {
            $config->statusMails = $kept;
        }

        $this->assertSame(1, $jobs());
    }

    public function testTheFooterShowsTheSellerFromTheSettings(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        service('settings')->set('Seller.companyName', 'Demo Ltd');
        service('settings')->set('Seller.companyId', '12345678');
        service('settings')->set('Seller.email', 'obchod@example.com');

        try {
            (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);
        } finally {
            service('settings')->forget('Seller.companyName');
            service('settings')->forget('Seller.companyId');
            service('settings')->forget('Seller.email');
        }

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString('Demo Ltd', $body);
        $this->assertStringContainsString(lang('Mail.seller.companyId') . ': 12345678', $body);
        $this->assertStringContainsString('obchod@example.com', $body);
    }

    public function testTheCustomerEmailGetsTheOptionalExtras(): void
    {
        $order  = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $config = config(Mail::class);

        $config->emailHelpLine = true;

        try {
            (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);
        } finally {
            $config->emailHelpLine = false;
        }

        $this->assertStringContainsString('data-mail-help', (string) ($this->email->archive['body'] ?? ''));
    }

    public function testTheHeaderIsTheShopNameAndTheSellerOnlyInTheFooter(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        service('settings')->set('Shop.name', 'Demo Shop');
        service('settings')->set('Seller.companyName', 'Jan Demo - DEMO');

        try {
            (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);
        } finally {
            service('settings')->forget('Seller.companyName');
            service('settings')->forget('Shop.name');
        }

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString('data-mail-brand>Demo Shop</td>', $body);
        $this->assertStringNotContainsString('data-mail-brand>Jan Demo', $body);
        $this->assertMatchesRegularExpression('#data-seller>\s*Jan Demo - DEMO#', $body);
    }

    public function testAFailedSendThrowsSoTheQueueRetries(): void
    {
        $order                    = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $this->email->returnValue = false;

        $this->expectException(RuntimeException::class);
        (new OrderMailer())->send($order->id, OrderMailer::CONFIRMATION);
    }

    public function testAMissingOrderIsSkipped(): void
    {
        (new OrderMailer())->send(999_999, OrderMailer::CONFIRMATION);

        $this->assertNull($this->email->archive);
    }

    public function testTheJobIsRegistered(): void
    {
        $this->assertSame(OrderMailJob::class, config('Queue')->resolveJobClass(OrderMailer::JOB));
    }
}
