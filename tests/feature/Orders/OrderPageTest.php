<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Core\Libraries\CountryNames;
use IgniterShop\Orders\Config\Orders;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Libraries\PaymentInstructions;
use IgniterShop\Orders\Models\PaymentModel;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Orders\Services\Tracking;
use IgniterShop\Payments\Config\Payments;
use IgniterShop\Payments\Data\PaymentQr;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Testing\SampleIban;
use Michalsn\CodeIgniterSignedUrl\Config\SignedUrl as SignedUrlConfig;
use Tests\Support\Payments\BankAccountFixtures;
use Tests\Support\Payments\FakePaymentQrProvider;
use Tests\Support\Settings\VatModeFixtures;

/**
 * @internal
 */
final class OrderPageTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use BankAccountFixtures;
    use CartFixtures;
    use FeatureTestTrait;
    use OrderFixtures;
    use SignsUrls;
    use VatModeFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->seedShop();
        $this->withCartCookie(null);
        $this->useSigningKey();
    }

    protected function tearDown(): void
    {
        auth()->logout();
        $this->restoreSigningKey();
        $this->forgetVatMode();
        $this->forgetBankAccount();

        parent::tearDown();
    }

    public function testSignedUrlShowsTheOrderWithPaymentInstructions(): void
    {
        $order = $this->order();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Orders.shop.title', [$order->number]));
        $result->assertSee('Produkt A-');
        $result->assertSee(lang('Orders.payment.details.reference'));
        $result->assertSee($order->number);
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function testTheOrderPageKeepsThePhoneMenuButton(): void
    {
        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($this->order())));

        $this->assertStringContainsString('<button type="button" data-menu-button', (string) $result->response()->getBody());
    }

    public function testABankTransferOrderShowsThePaymentQr(): void
    {
        config(Payments::class)->qrProviders = [FakePaymentQrProvider::class];
        $order                               = $this->order();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee('Scan the fake payment QR (' . Locales::default() . ')');
        $this->assertMatchesRegularExpression('/<section[^>]*data-payment-instructions.*?<\/section>/s', $result->getBody());
        preg_match('/<section[^>]*data-payment-instructions.*?<\/section>/s', $result->getBody(), $section);

        // The CSP allows no style attributes: the QR is an inline SVG sized by classes.
        $this->assertStringContainsString('data-payment-qr', $section[0]);
        $this->assertStringContainsString('<svg', $section[0]);
        $this->assertStringContainsString('role="img"', $section[0]);
        $this->assertStringContainsString('aria-label="Fake payment QR label (' . Locales::default() . ')"', $section[0]);
        $this->assertStringNotContainsString('style=', $section[0]);
        $this->assertStringNotContainsString('<script', $section[0]);
    }

    public function testThePaymentDetailsAreInTheBodyFontAndTheIbanAndAmountCanBeCopied(): void
    {
        $order = $this->order();
        $iban  = config(Payments::class)->bankIban;

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        preg_match('/<section[^>]*data-payment-instructions.*?<\/section>/s', $result->getBody(), $section);
        $html = $section[0];

        $this->assertStringNotContainsString('font-mono', $html);
        $this->assertStringContainsString('tabular-nums', $html);
        $this->assertStringContainsString('x-data="copyValue"', $html);
        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('aria-label="' . lang('Orders.payment.copyLabel', [lang('Orders.payment.details.iban')]) . '"', $html);
        // Without JavaScript there is nothing to copy with: the buttons and their message stay hidden
        $this->assertMatchesRegularExpression('/<span hidden data-copy-action>\s*<button/', $html);
        $this->assertMatchesRegularExpression('/<p [^>]*hidden data-copy-status/', $html);

        // The IBAN stays on one line and copies without spaces; the amount copies as a plain number
        $this->assertMatchesRegularExpression('/data-payment-row="iban".*?whitespace-nowrap.*?data-copy="' . preg_quote(str_replace(' ', '', $iban), '/') . '"/s', $html);
        $this->assertMatchesRegularExpression('/data-payment-row="amount_gross".*?data-copy="' . preg_quote(intdiv($order->total_gross, 100) . '.' . str_pad((string) ($order->total_gross % 100), 2, '0', STR_PAD_LEFT), '/') . '"/s', $html);
        $this->assertMatchesRegularExpression('/data-payment-row="reference".*?data-copy="' . preg_quote($order->number, '/') . '"/s', $html);
        $this->assertStringNotContainsString('data-copy="Produkt', $html);
        $this->assertSame(3, substr_count($html, 'data-copy="'));
        $this->assertStringContainsString(lang('Orders.payment.copied'), $html);
    }

    public function testTheBeneficiaryAndTheBicHaveNoCopyButton(): void
    {
        $order = $this->order();
        $this->db->table('payments')->where('order_id', $order->id)->update(['payload' => json_encode([
            'type'        => 'offline',
            'message_key' => 'Payments.bankTransfer.instructions',
            'details'     => ['beneficiary' => 'Shop s. r. o.', 'iban' => config(Payments::class)->bankIban, 'bic' => 'TATRSKBX', 'reference' => $order->number, 'amount_gross' => $order->total_gross, 'due_days' => 7, 'order_number' => $order->number],
        ], JSON_THROW_ON_ERROR)]);

        $payment      = model(PaymentModel::class, false)->firstPayment($order->id);
        $instructions = PaymentInstructions::present($payment, Locales::default(), $order->currency);

        $this->assertNotNull($instructions);

        $copy = [];

        foreach ($instructions['rows'] as $row) {
            $copy[$row['key']] = $row['copy'];
        }

        $this->assertNull($copy['beneficiary']);
        $this->assertNull($copy['bic']);
        $this->assertNotNull($copy['iban']);
    }

    public function testWithoutAProviderABankTransferOrderHasNoQr(): void
    {
        config(Payments::class)->qrProviders = [];
        $order                               = $this->order();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Orders.payment.details.reference'));
        $this->assertStringContainsString('data-payment-instructions', $result->getBody());
        $this->assertStringNotContainsString('data-payment-qr', $result->getBody());
        $this->assertStringNotContainsString('<svg role="img"', $result->getBody());
    }

    public function testAnOrderPlacedWithBankTransferStillShowsItsAccountWhenTheShopHasNoneNow(): void
    {
        $iban  = SampleIban::generate();
        $order = $this->order();
        $this->db->table('payments')->where('order_id', $order->id)->update(['payload' => json_encode([
            'type'        => 'offline',
            'message_key' => 'Payments.bankTransfer.instructions',
            'details'     => ['iban' => $iban, 'reference' => $order->number, 'amount_gross' => $order->total_gross, 'due_days' => 7, 'order_number' => $order->number],
        ], JSON_THROW_ON_ERROR)]);
        $this->withoutBankAccount();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee($iban);
        $result->assertSee(lang('Orders.payment.details.reference'));
    }

    public function testAnOrderWithoutAnIbanInItsInstructionsShowsNoEmptyRowAndNoQr(): void
    {
        config(Payments::class)->qrProviders = [FakePaymentQrProvider::class];
        $order                               = $this->order();
        $this->db->table('payments')->where('order_id', $order->id)->update(['payload' => json_encode([
            'type'        => 'offline',
            'message_key' => 'Payments.bankTransfer.instructions',
            'details'     => ['iban' => '', 'reference' => $order->number, 'amount_gross' => $order->total_gross, 'due_days' => 7, 'order_number' => $order->number],
        ], JSON_THROW_ON_ERROR)]);

        $payment      = model(PaymentModel::class, false)->firstPayment($order->id);
        $instructions = PaymentInstructions::present($payment, Locales::default(), $order->currency);

        $this->assertNotNull($instructions);
        $this->assertNotInstanceOf(PaymentQr::class, $instructions['qr']);
        $this->assertNotContains(lang('Orders.payment.details.iban'), array_column($instructions['rows'], 'label'));

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));
        $result->assertOK();
        $result->assertSee(lang('Orders.payment.details.reference'));
        $this->assertStringNotContainsString('data-payment-qr', $result->getBody());
    }

    public function testTheQrCarriesTheOrdersPayment(): void
    {
        config(Payments::class)->qrProviders = [FakePaymentQrProvider::class];
        $order                               = $this->order();
        $payment                             = model(PaymentModel::class, false)->firstPayment($order->id);

        $instructions = PaymentInstructions::present($payment, Locales::default(), $order->currency);

        $this->assertNotNull($instructions);
        $this->assertInstanceOf(PaymentQr::class, $instructions['qr']);
        // No seller name and no configured beneficiary: the field stays empty
        $this->assertSame(
            'FAKEQR|' . str_replace(' ', '', (string) config(Payments::class)->bankIban) . '||' . $order->total_gross . '|EUR|' . $order->number . '||' . lang('Payments.paymentQr.note', [$order->number]),
            $instructions['qr']->payload,
        );

        // The code is in the order's currency, and a standard that cannot express it draws none.
        $unsupported = PaymentInstructions::present($payment, Locales::default(), FakePaymentQrProvider::UNSUPPORTED_CURRENCY);
        $this->assertNotNull($unsupported);
        $this->assertNotInstanceOf(PaymentQr::class, $unsupported['qr']);
    }

    public function testACashOnDeliveryOrderHasNoQr(): void
    {
        config(Payments::class)->qrProviders = [FakePaymentQrProvider::class];
        $order                               = $this->placeOrder([$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1], ['paymentMethodCode' => 'cash_on_delivery']);

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertDontSee('Scan the fake payment QR');
        $this->assertStringNotContainsString('data-payment-qr', $result->getBody());
    }

    public function testAVatPayerOrderShowsItsVat(): void
    {
        $this->sellerIsVatPayer();
        $order = $this->order();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Orders.fields.vat_included'));
        $result->assertSee(lang('Orders.fields.vat_breakdown'));
        $result->assertDontSee(lang('Orders.notVatPayer'));
    }

    public function testTheAddressesShowTheCountryNameNotItsCode(): void
    {
        $order = $this->order();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(CountryNames::name('SK', Locales::default()));
        $this->assertStringNotContainsString('<br>SK', preg_replace('/\s+/', '', $result->getBody()) ?? '');
    }

    public function testFreeShippingIsLabelledNotShownAsAZeroAmount(): void
    {
        $order = $this->order();
        $this->assertGreaterThan(0, (int) $order->shipping_gross);
        db_connect()->table('orders')->where('id', $order->id)->update(['shipping_gross' => 0]);

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Orders.fields.free'));
        $result->assertDontSee(format_money(0, Locales::default()));
    }

    public function testTheVatBreakdownShowsTheRateWithoutTrailingZeros(): void
    {
        $this->sellerIsVatPayer();
        $order = $this->order();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertSee(format_percent('23.00', Locales::default()));
        $result->assertDontSee('23.00');
    }

    public function testANonVatPayerOrderShowsTheNoteInsteadOfVat(): void
    {
        $this->sellerIsVatPayer(false);
        $order = $this->order();

        // A later change of the setting does not change the order.
        $this->sellerIsVatPayer();
        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Orders.notVatPayer'));
        $result->assertDontSee(lang('Orders.fields.vat_included'));
        $result->assertDontSee(lang('Orders.fields.vat_breakdown'));
        $result->assertSee(format_money($order->total_gross));
    }

    public function testThePublicIdAloneShowsNothing(): void
    {
        $order = $this->order();

        $this->assertNotFound('orders/' . $order->public_id);
    }

    public function testATamperedOrForeignSignatureShowsNothing(): void
    {
        $order = $this->order();
        $other = $this->order('other@example.com');
        $url   = $this->relativeUrl((new OrderLinks())->signedUrl($other));

        $this->assertNotFound(str_replace($other->public_id, $order->public_id, $url));
        $this->assertNotFound('orders/' . $order->public_id . '?signature=abc');
    }

    public function testALinkSignedWithAnotherAlgorithmShowsNothing(): void
    {
        $order  = $this->order();
        $config = config(SignedUrlConfig::class);

        // A link that names its own algorithm, correctly signed with it.
        $config->algorithm           = 'md5';
        $config->includeAlgorithmKey = true;
        Services::resetSingle('signedurl');
        $url = $this->relativeUrl((new OrderLinks())->signedUrl($order));

        $config->algorithm = 'sha256';
        Services::resetSingle('signedurl');

        try {
            $this->assertStringContainsString('algorithm=md5', $url);
            $this->assertNotFound($url);

            // The configured algorithm, named in the link, still works.
            $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->assertOK();
        } finally {
            $config->includeAlgorithmKey = false;
            Services::resetSingle('signedurl');
        }
    }

    public function testUnknownOrderShowsNothing(): void
    {
        $this->assertNotFound('orders/01ARZ3NDEKTSV4RRFFQ69G5FAV');
    }

    public function testOwnerSeesTheOrderWhileSignedIn(): void
    {
        $user  = $this->makeUser();
        $order = $this->order('jana@example.com', (int) $user->id);

        $this->actingAs($user)->get('orders/' . $order->public_id)->assertOK();
    }

    public function testAnotherUserSeesNothing(): void
    {
        $owner = $this->makeUser();
        $order = $this->order('jana@example.com', (int) $owner->id);

        $this->actingAs($this->makeUser());
        $this->assertNotFound('orders/' . $order->public_id);
    }

    public function testTheTrackingIsShown(): void
    {
        $order = (new Tracking())->save($this->order(), 'Z123', 'https://carrier.example.com/t/Z123');

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Orders.fields.tracking_number'));
        $result->assertSee('Z123', 'a');
    }

    public function testTheOrderPageShowsTheProgressWhateverTheMailSetting(): void
    {
        $this->assertFalse(config(Orders::class)->mailProgress);
        $order = (new OrderStatus())->change($this->order(), Status::Processing);

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee('data-order-progress');
        $result->assertSee(lang('Orders.mail.progress.shipped'));
        $result->assertSee('data-step="processing" data-state="current"');
        $result->assertSee('data-step="shipped" data-state="todo"');
        $result->assertSee(lang('Orders.shop.stepDone'));
        $result->assertSee(lang('Orders.shop.stepTodo'));
    }

    public function testACancelledOrderShowsNoProgress(): void
    {
        $order = (new OrderStatus())->change($this->order(), Status::Processing);

        $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->assertSee('data-order-progress');

        $order = (new OrderStatus())->change($order, Status::Cancelled);

        $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->assertDontSee('data-order-progress');
    }

    public function testTheOrderPageShowsItemPicturesAndPersonalisationWhateverTheMailSetting(): void
    {
        $this->assertFalse(config(Orders::class)->mailItemImages);
        $variant = $this->makeVariant('IMG-' . bin2hex(random_bytes(4)), 1000);
        $product = (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $variant]);
        $now     = date('Y-m-d H:i:s');
        $this->db->table('product_images')->insert([
            'product_id' => $product, 'variant_id' => null, 'path' => 'page-pic.jpg', 'width' => 1600, 'height' => 1200,
            'position'   => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $order = $this->placeOrder([$variant => 1, $this->makeVariant('NOIMG-' . bin2hex(random_bytes(4)), 1000) => 1]);
        $this->db->table('order_items')->where('order_id', $order->id)->where('variant_id', $variant)->update(['personalization' => "Anna\nBest wishes"]);

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $this->assertSame(1, substr_count($result->getBody(), 'data-item-image'), 'only the item with a picture gets one');
        $this->assertMatchesRegularExpression('#<img src="[^"]*page-pic\.jpg-\d+\.jpg"[^>]*data-item-image#', $result->getBody());
        $result->assertSee('data-personalization');
        $result->assertSee('Best wishes');
    }

    public function testTheOwnerSeesTheOrderInTheAccountLayout(): void
    {
        $user  = $this->makeUser();
        $order = $this->order('jana@example.com', (int) $user->id);

        $result = $this->actingAs($user)->get('orders/' . $order->public_id);

        $result->assertOK();
        $this->assertMatchesRegularExpression('#<a href="[^"]*account/orders"[^>]*aria-current="page"#', $result->getBody());
        $this->assertMatchesRegularExpression('#class="[^"]*\bpanel\b#', $result->getBody());
        $result->assertSee(lang('Orders.shop.title', [$order->number]));
    }

    public function testTheOwnerGetsAWayBackToTheOrderList(): void
    {
        $user  = $this->makeUser();
        $order = $this->order('jana@example.com', (int) $user->id);

        $owner = $this->actingAs($user)->get('orders/' . $order->public_id);
        $this->assertMatchesRegularExpression('#<a href="[^"]*account/orders"[^>]*data-back-to-orders#', $owner->getBody());
        $owner->assertSee(lang('Orders.shop.allOrders'));
    }

    public function testAGuestGetsNoWayBackToTheOrderList(): void
    {
        $order = $this->order();

        $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->assertDontSee('data-back-to-orders');
    }

    public function testTheStatusIsInTheFactsOnlyWithoutProgressSteps(): void
    {
        $order = (new OrderStatus())->change($this->order(), Status::Processing);
        $url   = $this->relativeUrl((new OrderLinks())->signedUrl($order));

        $result = $this->get($url);
        $result->assertSee('data-order-facts');
        $result->assertDontSee('data-order-status');

        $order = (new OrderStatus())->change($order, Status::Cancelled);

        $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->assertSee('data-order-status');
    }

    public function testACompletedOrderStillShowsItsStatus(): void
    {
        $order = (new OrderStatus())->change((new OrderStatus())->change($this->order(), Status::Processing), Status::Shipped);
        $url   = $this->relativeUrl((new OrderLinks())->signedUrl($order));

        $this->get($url)->assertDontSee('data-order-status');

        $order = (new OrderStatus())->change($order, Status::Completed);

        $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)))->assertSee('data-order-status');
    }

    public function testAGuestWithASignedLinkKeepsTheShopLayout(): void
    {
        $order = $this->order();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $this->assertStringNotContainsString('<nav aria-label="' . lang('Account.nav.label') . '"', $result->getBody());
    }

    public function testASignedInNonOwnerWithTheOwnersSignedLinkGetsTheShopLayout(): void
    {
        $owner = $this->makeUser();
        $order = $this->order('jana@example.com', (int) $owner->id);

        $result = $this->actingAs($this->makeUser())->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $this->assertStringNotContainsString('<nav aria-label="' . lang('Account.nav.label') . '"', $result->getBody());
    }

    private function order(string $email = 'jana@example.com', ?int $userId = null): Order
    {
        return $this->placeOrder([$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1], ['email' => $email, 'userId' => $userId]);
    }

    private function assertNotFound(string $path): void
    {
        try {
            $status = $this->get($path)->response()->getStatusCode();
        } catch (PageNotFoundException) {
            $status = 404; // the 404 page
        }

        $this->assertSame(404, $status);
    }
}
