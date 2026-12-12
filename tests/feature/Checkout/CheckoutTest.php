<?php

declare(strict_types=1);

namespace Tests\Feature\Checkout;

use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Checkout\Config\Checkout as CheckoutConfig;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Pages\Database\Seeds\LegalPagesSeeder;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Testing\Payments\OnlineGatewayFixtures;
use IgniterShop\Testing\SampleIban;
use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Discounts\DiscountFixtures;
use Tests\Support\Payments\BankAccountFixtures;
use Tests\Support\Settings\VatModeFixtures;

/**
 * @internal
 */
final class CheckoutTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use BankAccountFixtures;
    use CartFixtures;
    use DiscountFixtures;
    use OnlineGatewayFixtures;
    use FeatureTestTrait {
        populateGlobals as private populateRequestGlobals;
    }
    use OrderFixtures;
    use SignsUrls;
    use VatModeFixtures;

    /**
     * Cookies the next requests carry.
     *
     * @var array<string, string>
     */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->seedShop();
        $this->seed(LegalPagesSeeder::class);
        $this->withCartCookie(null);
        $this->useSigningKey();

        // A fresh rate limit for every test
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');
    }

    protected function tearDown(): void
    {
        $this->forgetOnlineGateway();
        auth()->logout();
        $this->restoreSigningKey();
        $this->forgetVatMode();
        $this->forgetBankAccount();
        service('settings')->forget('Seller.countryCode');
        Services::resetSingle('cache');
        Services::resetSingle('throttler');

        parent::tearDown();
    }

    /**
     * FeatureTestTrait has no way to send cookies; add them to each request.
     *
     * @param array<array-key, mixed>|null $params
     */
    protected function populateGlobals(string $name, IncomingRequest $request, ?array $params = null): IncomingRequest
    {
        $request = $this->populateRequestGlobals($name, $request, $params);
        $request->setGlobal('cookie', $this->cookies);

        return $request;
    }

    public function testTheOrderBarAtTheTopShowsTheTotalAndTheItems(): void
    {
        $this->useCart($this->cart());

        $body = (string) $this->get('checkout')->response()->getBody();

        $this->assertStringContainsString('data-checkout-bar', $body);
        $bar = substr($body, (int) strpos($body, 'data-checkout-bar'), (int) strpos($body, '<form action=') - (int) strpos($body, 'data-checkout-bar'));
        $this->assertStringContainsString(lang('Checkout.showOrder'), $bar);
        $this->assertStringContainsString('id="checkout-bar-total"', $bar);
        $this->assertStringContainsString(format_money(2000), $bar);
        $this->assertStringContainsString('Produkt A-1', $bar);
        $this->assertStringContainsString('id="checkout-bar-totals"', $bar);
        // The bar is closed, and the full summary stays beside the form.
        $this->assertStringNotContainsString(' open', substr($bar, 0, (int) strpos($bar, '>')));
        $this->assertStringContainsString('id="checkout-totals"', $body);
        $this->assertSame(1, substr_count($body, 'id="checkout-totals"'));
        $this->assertStringNotContainsString('hx-swap-oob', $body);
    }

    public function testChoosingShippingOrPaymentIsAnnouncedInTheLiveRegion(): void
    {
        $this->useCart($this->cart());

        $page = $this->get('checkout');
        $this->assertSame(1, preg_match('/<div id="cart-status"[^>]*aria-live="polite"[^>]*><\/div>/', (string) $page->response()->getBody()));

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/methods', $this->csrf(['shipping_method_code' => 'courier']));
        $this->assertStringContainsString('id="cart-status" hx-swap-oob="innerHTML">' . esc(lang('Cart.announceShipping', [lang('Shipping.seed.courier.name'), format_money(2490)])) . '<', (string) $result->response()->getBody());

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/methods', $this->csrf(['shipping_method_code' => 'courier', 'payment_method_code' => 'cash_on_delivery']));
        $this->assertStringContainsString('id="cart-status" hx-swap-oob="innerHTML">' . esc(lang('Cart.announcePayment', [lang('Payments.seed.cashOnDelivery.name'), format_money(2640)])) . '<', (string) $result->response()->getBody());
    }

    public function testChoosingShippingUpdatesTheTotalOfTheBarOutOfBand(): void
    {
        $this->useCart($this->cart());

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/methods', $this->csrf(['shipping_method_code' => 'courier', 'payment_method_code' => 'cash_on_delivery']));

        $result->assertSee('id="checkout-bar-total"');
        $result->assertSee('data-checkout-bar-total hx-swap-oob="true">' . esc(format_money(2640)) . '<');
        $body = (string) $result->response()->getBody();

        foreach (['checkout-totals', 'checkout-bar-totals'] as $id) {
            $this->assertSame(1, substr_count($body, 'id="' . $id . '"'), $id);
            $this->assertSame(1, preg_match('/id="' . $id . '"[^>]*hx-swap-oob="true"/', $body), $id);
        }
    }

    public function testFreeShippingIsLabelledInTheTotalsNotShownAsAZeroAmount(): void
    {
        $this->useCart($this->cart());

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/methods', $this->csrf(['shipping_method_code' => 'pickup', 'payment_method_code' => 'cash_on_delivery']));

        $this->assertStringContainsString(lang('Checkout.shipping') . '</dt><dd>' . lang('Checkout.free') . '</dd>', (string) $result->response()->getBody());
    }

    public function testWithoutACartGoesBackToTheCartInTheVisitorsLanguage(): void
    {
        setting('Languages.enabled', [Locales::second()]);

        $this->get(Locales::second() . '/checkout')->assertRedirectTo(url_to(Locales::second() . ':cart'));
    }

    public function testWithoutACartGoesBackToTheCart(): void
    {
        $this->get('checkout')->assertRedirectTo(url_to('cart'));
        $this->post('checkout', $this->csrf($this->validInput()))->assertRedirectTo(url_to('cart'));
        $this->seeNumRecords(0, 'orders', []);
    }

    public function testShowsTheFormWithTheCartAndATermsCheckbox(): void
    {
        $this->useCart($this->cart());

        $result = $this->get('checkout');

        $result->assertOK();
        $result->assertSee(lang('Checkout.title'));
        $result->assertSee('Produkt A-1');
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('name="terms" value="1" class="check" id="checkout-terms" required data-check', $body);
        $this->assertStringContainsString('name="marketing_consent" value="1" class="check">', $body);
        $this->assertStringContainsString('name="' . csrf_token() . '"', $body);
        // A guest is offered to sign in, the same for every guest.
        $result->assertSee(lang('Checkout.haveAccount'));
        $this->assertStringContainsString('href="' . esc(url_to('login'), 'attr') . '"', $body);
    }

    public function testTheCartPageLinksToCheckout(): void
    {
        $this->useCart($this->cart());

        $this->get('cart')->assertSee(lang('Checkout.continue'));
    }

    public function testRefusesInvalidInput(): void
    {
        $this->useCart($this->cart());

        $cases = [
            ['terms' => ''],
            ['billing_zip' => '8/1'],
            ['email' => 'not-an-e-mail'],
            ['is_company' => '1', 'company_name' => 'Demo Ltd', 'company_id' => '1'],
            ['vat_id' => 'CZ123', 'is_company' => '1', 'company_name' => 'Firma', 'company_id' => '12345678'],
            ['ship_to_billing' => '', 'shipping_street' => ''],
            ['shipping_method_code' => ''],
        ];

        foreach ($cases as $case) {
            $result = $this->post('checkout', $this->csrf([...$this->validInput(), ...$case]));

            $result->assertRedirectTo(url_to('checkout'));
            $errors = session()->getFlashdata('errors');
            $this->assertIsArray($errors);
            $this->assertNotSame([], $errors, (string) json_encode($case));
        }

        $this->seeNumRecords(0, 'orders', []);
    }

    #[DataProvider('provideACompanyOrdersWithTheBusinessIdsOfItsCountry')]
    public function testACompanyOrdersWithTheBusinessIdsOfItsCountry(string $country, string $zip, string $companyId, string $taxId, string $vatId): void
    {
        $this->useCart($this->cart());
        $input = [
            ...$this->validInput(),
            'billing_country_code' => $country,
            'billing_zip'          => $zip,
            'shipping_method_code' => 'pickup',
            'is_company'           => '1',
            'company_name'         => 'Firma',
            'company_id'           => $companyId,
            'tax_id'               => $taxId,
        ];

        // The VAT id of another country is refused, with a message that says what is expected.
        $this->post('checkout', $this->csrf([...$input, 'vat_id' => 'XX123456789']))->assertRedirectTo(url_to('checkout'));
        $this->assertSame(['vat_id' => lang('Customers.validation.vat_id_prefixed', [substr($vatId, 0, 2)])], session()->getFlashdata('errors'));
        $this->seeNumRecords(0, 'orders', []);

        $this->post('checkout', $this->csrf([...$input, 'vat_id' => strtolower($vatId)]));

        $this->assertNull(session()->getFlashdata('errors'));
        $this->seeNumRecords(1, 'orders', []);
        $this->seeInDatabase('customers', ['company_id' => $companyId, 'tax_id' => $taxId, 'vat_id' => $vatId]);

        $order = model(OrderModel::class, false)->first();
        $this->assertInstanceOf(Order::class, $order);
        $this->assertSame($country, $order->billing_address['country_code'] ?? null);
        $this->assertSame($vatId, $order->billing_address['vat_id'] ?? null);
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function provideACompanyOrdersWithTheBusinessIdsOfItsCountry(): iterable
    {
        yield 'Czech' => ['CZ', '110 00', '27082440', 'CZ27082440', 'CZ27082440'];

        yield 'German' => ['DE', '10115', 'HRB 12345', '12/345/67890', 'DE123456789'];

        yield 'Greek' => ['GR', '105 57', '123456789', '123456789', 'EL123456789'];
    }

    public function testWithoutAHomeCountryEveryCountryIsOfferedAndNoneIsPreselected(): void
    {
        $this->shopCountries('', []);
        $this->useCart($this->cart());

        $body = (string) $this->get('checkout')->response()->getBody();

        $this->assertStringContainsString('<option value="" selected>' . lang('Checkout.chooseCountry') . '</option>', $body);
        $this->assertSame(250 * 2, substr_count($body, '<option value='));
        $this->assertStringContainsString('<option value="JP">', $body);
        $this->assertStringNotContainsString(' selected>Slovensko', $body);

        // The country is required: nothing is assumed.
        $input = $this->validInput();
        unset($input['billing_country_code']);
        $this->post('checkout', $this->csrf($input))->assertRedirectTo(url_to('checkout'));
        $this->assertSame(['billing_country_code' => lang('Checkout.messages.country.required')], session()->getFlashdata('errors'));
    }

    public function testTheSellersCountryIsTheOnlyOneOfferedUnlessConfigured(): void
    {
        $this->shopCountries('DE', []);
        $this->useCart($this->cart());

        $body = (string) $this->get('checkout')->response()->getBody();

        $this->assertSame(2, substr_count($body, '<option value="DE" selected>' . esc(self::country('DE')) . '</option>'));
        $this->assertSame(2, substr_count($body, '<option value='));
        $this->assertStringContainsString('de.svg"', $body);
        // The business ids start in the format of the preselected country.
        $this->assertStringContainsString('name="vat_id" value="" placeholder="DE123456789"', $body);
        $this->assertStringContainsString('data-business-ids="', $body);
    }

    public function testConfiguredCountriesAreOfferedInTheirOrder(): void
    {
        $this->shopCountries('AT', ['DE', 'AT', 'CH']);
        $this->useCart($this->cart());

        $body = (string) $this->get('checkout')->response()->getBody();

        $this->assertSame(1, preg_match('#<option value="DE">' . preg_quote(esc(self::country('DE')), '#') . '</option><option value="AT" selected>' . preg_quote(esc(self::country('AT')), '#') . '</option><option value="CH">' . preg_quote(esc(self::country('CH')), '#') . '</option>#', $body));
    }

    public function testRefusesAShippingMethodThatDoesNotShipThere(): void
    {
        $this->useCart($this->cart());

        $result = $this->post('checkout', $this->csrf([...$this->validInput(), 'billing_country_code' => 'CZ', 'billing_zip' => '110 00']));

        $result->assertRedirectTo(url_to('checkout'));
        $this->assertArrayHasKey('shipping_method_code', (array) session()->getFlashdata('errors'));
        $this->seeNumRecords(0, 'orders', []);
    }

    public function testRefusesAPaymentMethodNotAllowedWithTheShipping(): void
    {
        $this->useCart($this->cart());

        $result = $this->post('checkout', $this->csrf([...$this->validInput(), 'shipping_method_code' => 'pickup', 'payment_method_code' => 'cash_on_delivery']));

        $result->assertRedirectTo(url_to('checkout'));
        $this->assertSame(['payment_method_code' => lang('Checkout.errors.paymentNotAllowed')], session()->getFlashdata('errors'));
        $this->seeNumRecords(0, 'orders', []);
    }

    public function testListsOnlyPaymentMethodsAllowedWithTheChosenShipping(): void
    {
        $cart = $this->cart();
        $this->db->table('carts')->where('id', $cart->id)->update(['shipping_method_code' => 'pickup']);
        $this->useCart($cart);

        $result = $this->get('checkout');

        $result->assertOK();
        $result->assertSee('id="checkout-methods"');
        // The swap keeps the scroll position and the focus on the chosen radio (its id survives the swap)
        $result->assertSee('hx-swap="outerHTML show:none focus-scroll:false"');
        $result->assertSee('id="checkout-payment-method-bank_transfer"');
        $result->assertSee('value="bank_transfer"');
        $result->assertDontSee('value="cash_on_delivery"');
    }

    public function testBankTransferIsNotOfferedWithoutAnAccount(): void
    {
        $this->withoutBankAccount();
        $this->useCart($this->cart());

        $checkout = $this->get('checkout');
        $checkout->assertOK();
        $checkout->assertDontSee('value="bank_transfer"');
        $checkout->assertSee('value="cash_on_delivery"');

        $cart = $this->get('cart');
        $cart->assertOK();
        $cart->assertDontSee('value="bank_transfer"');
    }

    public function testBankTransferIsOfferedWithAnAccount(): void
    {
        $this->useBankIban(SampleIban::generate());
        $this->useCart($this->cart());

        $this->get('checkout')->assertSee('value="bank_transfer"');
        $this->get('cart')->assertSee('value="bank_transfer"');
    }

    public function testACartThatStillHoldsBankTransferFallsBackToAnotherMethod(): void
    {
        $cart = $this->cart();
        $this->db->table('carts')->where('id', $cart->id)->update(['shipping_method_code' => 'courier', 'payment_method_code' => 'bank_transfer']);
        $this->withoutBankAccount();
        $this->useCart($cart);

        // The page renders: no radio is offered for it, none is checked, no fee.
        $page = $this->get('checkout');
        $page->assertOK();
        $page->assertDontSee('value="bank_transfer"');
        $this->assertStringNotContainsString('value="cash_on_delivery" checked', (string) $page->response()->getBody());

        // Sending it anyway places no order; the customer is sent back to pick another.
        $refused = $this->post('checkout', $this->csrf($this->validInput()));
        $refused->assertRedirectTo(url_to('checkout'));
        $this->assertIsArray(session()->getFlashdata('errors'));
        $this->seeNumRecords(0, 'orders', []);

        // The methods step drops it with the usual message.
        $methods = $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/methods', $this->csrf(['shipping_method_code' => 'courier', 'payment_method_code' => 'bank_transfer']));
        $methods->assertOK();
        $methods->assertSee(lang('Checkout.paymentCleared'));
        $this->seeInDatabase('carts', ['id' => $cart->id, 'payment_method_code' => 'bank_transfer']);

        // Another method goes through.
        $placed = $this->withHeaders([])->post('checkout', $this->csrf([...$this->validInput(), 'payment_method_code' => 'cash_on_delivery']));
        $placed->assertRedirect();
        $this->seeInDatabase('orders', ['email' => 'jana@example.com', 'payment_method_code' => 'cash_on_delivery']);
    }

    public function testChangingTheShippingDropsAPaymentNotAllowedWithIt(): void
    {
        $cart = $this->cart();
        $this->db->table('carts')->where('id', $cart->id)->update(['shipping_method_code' => 'courier', 'payment_method_code' => 'cash_on_delivery']);
        $this->useCart($cart);

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/methods', $this->csrf(['shipping_method_code' => 'pickup', 'payment_method_code' => 'cash_on_delivery']));

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringNotContainsString('<html', $body);
        $result->assertSee(lang('Checkout.paymentReplaced', [(string) (new PaymentService())->find('bank_transfer')?->name]));
        $result->assertDontSee('value="cash_on_delivery"');
        $result->assertSee('id="checkout-totals" class="mt-4 space-y-2 border-t-2 border-line pt-4 text-sm" hx-swap-oob="true"');
        // Pickup leaves bank transfer as the only payment method, so it is chosen.
        $this->seeInDatabase('carts', ['id' => $cart->id, 'shipping_method_code' => 'pickup', 'payment_method_code' => 'bank_transfer']);
    }

    public function testChoosingMethodsSavesThemOnTheCart(): void
    {
        $cart = $this->cart();
        $this->useCart($cart);

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/methods', $this->csrf(['shipping_method_code' => 'courier', 'payment_method_code' => 'cash_on_delivery']));

        $result->assertOK();
        // Stable ids let htmx put the focus back; they must not collide with the address fields (checkout-shipping-zip, ...)
        $result->assertSee('id="checkout-shipping-method-courier"');
        $result->assertSee('id="checkout-payment-method-cash_on_delivery"');
        $result->assertSee('value="cash_on_delivery" checked');
        $result->assertSee(format_money(2640)); // 20.00 + 4.90 + 1.50
        $this->seeInDatabase('carts', ['id' => $cart->id, 'shipping_method_code' => 'courier', 'payment_method_code' => 'cash_on_delivery']);

        // Without htmx: back to the checkout page.
        $this->withHeaders([])->post('checkout/methods', $this->csrf(['shipping_method_code' => 'pickup']))->assertRedirectTo(url_to('checkout'));
        $this->seeInDatabase('carts', ['id' => $cart->id, 'shipping_method_code' => 'pickup', 'payment_method_code' => null]);
    }

    public function testTheOnlyShippingAndPaymentMethodArePreselected(): void
    {
        $this->db->table('shipping_methods')->where('code', 'pickup')->update(['is_active' => 0]);
        $this->withoutBankAccount();
        $cart = $this->cart();
        $this->useCart($cart);

        $page = $this->get('checkout');

        $page->assertOK();
        $page->assertSee('value="courier" checked');
        $page->assertSee('value="cash_on_delivery" checked');
        $this->seeInDatabase('carts', ['id' => $cart->id, 'shipping_method_code' => 'courier', 'payment_method_code' => 'cash_on_delivery']);
        $page->assertSee(format_money(2640)); // 20.00 + 4.90 + 1.50
    }

    public function testTheCartPreselectsTheOnlyShippingAndPaymentMethodToo(): void
    {
        $this->db->table('shipping_methods')->where('code', 'pickup')->update(['is_active' => 0]);
        $this->withoutBankAccount();
        $cart = $this->cart();
        $this->useCart($cart);

        $body = (string) $this->get('cart')->response()->getBody();

        $this->assertMatchesRegularExpression('/value="courier"\s+checked/', $body);
        $this->assertMatchesRegularExpression('/value="cash_on_delivery"\s+checked/', $body);
        $this->seeInDatabase('carts', ['id' => $cart->id, 'shipping_method_code' => 'courier', 'payment_method_code' => 'cash_on_delivery']);
    }

    public function testNothingIsPreselectedWhileThereIsAChoice(): void
    {
        $cart = $this->cart();
        $this->useCart($cart);

        $page = $this->get('checkout');

        $page->assertOK();
        $page->assertDontSee('value="courier" checked');
        $page->assertDontSee('value="pickup" checked');
        $this->seeInDatabase('carts', ['id' => $cart->id, 'shipping_method_code' => null, 'payment_method_code' => null]);
    }

    public function testAMethodTheCustomerChoseIsNotReplacedByThePreselection(): void
    {
        $this->db->table('shipping_methods')->where('code', 'pickup')->update(['is_active' => 0]);
        $cart = $this->cart();
        $this->db->table('carts')->where('id', $cart->id)->update(['shipping_method_code' => 'courier', 'payment_method_code' => 'bank_transfer']);
        $this->useCart($cart);

        $this->get('checkout')->assertOK();

        $this->seeInDatabase('carts', ['id' => $cart->id, 'shipping_method_code' => 'courier', 'payment_method_code' => 'bank_transfer']);
    }

    public function testAStoredShippingMethodThatIsNoLongerAvailableCountsAsNoneChosen(): void
    {
        $this->db->table('shipping_methods')->where('code', 'pickup')->update(['is_active' => 0]);
        $cart = $this->cart();
        $this->db->table('carts')->where('id', $cart->id)->update(['shipping_method_code' => 'gone']);
        $this->useCart($cart);

        $this->get('checkout')->assertOK();

        $this->seeInDatabase('carts', ['id' => $cart->id, 'shipping_method_code' => 'courier']);
    }

    public function testASinglePaymentMethodIsPreselectedWhileNoShippingIsChosen(): void
    {
        $this->db->table('payment_methods')->where('code', 'cash_on_delivery')->update(['is_active' => 0]);
        $this->useBankIban(SampleIban::generate());
        $cart = $this->cart();
        $this->useCart($cart);

        $this->get('checkout')->assertOK();

        $this->seeInDatabase('carts', ['id' => $cart->id, 'shipping_method_code' => null, 'payment_method_code' => 'bank_transfer']);
    }

    public function testAnOrderedOrEmptyCartIsLeftAlone(): void
    {
        $this->db->table('shipping_methods')->where('code', 'pickup')->update(['is_active' => 0]);
        $this->withoutBankAccount();
        $service = new CartService();

        $empty = $service->create();
        $this->assertNull($service->preselectSingleMethods($empty)->shipping_method_code);
        $this->seeInDatabase('carts', ['id' => $empty->id, 'shipping_method_code' => null, 'payment_method_code' => null]);

        $ordered = $this->cart();
        $this->db->table('carts')->where('id', $ordered->id)->update(['order_id' => $this->insertOrderRow()]);
        $ordered = model(CartModel::class, false)->find($ordered->id);
        $this->assertInstanceOf(Cart::class, $ordered);
        $this->assertNull($service->preselectSingleMethods($ordered)->shipping_method_code);
        $this->seeInDatabase('carts', ['id' => $ordered->id, 'shipping_method_code' => null]);
    }

    public function testTheErrorFlashShowsOnTheCheckout(): void
    {
        $this->useCart($this->cart());

        $page = $this->withSession(['error' => 'The form expired.', '__ci_vars' => ['error' => 'new']])->get('checkout');

        $page->assertOK();
        $this->assertStringContainsString('<p role="alert" class="alert alert-danger mt-6">The form expired.</p>', (string) $page->response()->getBody());
    }

    public function testTheCouponConfirmationShowsAfterAPlainRedirectToTheCheckout(): void
    {
        $this->makeDiscount(['code' => 'TEN'], name: 'Desať percent');
        $this->useCart($this->cart());

        // No htmx: the answer is a redirect carrying the confirmation as a flash message.
        $this->post('checkout/coupon', $this->csrf(['coupon_code' => 'TEN']))->assertRedirectTo(url_to('checkout'));
        $page = $this->withSession($_SESSION)->get('checkout');

        $page->assertOK();
        $this->assertStringContainsString('<p role="status" class="alert alert-success mt-6">' . esc(lang('Cart.coupon.applied')) . '</p>', (string) $page->response()->getBody());
        $this->assertSame(1, substr_count((string) $page->response()->getBody(), esc(lang('Cart.coupon.applied'))));
    }

    public function testPlacesTheOrderAndShowsTheThankYouPage(): void
    {
        $cart = $this->cart();
        $this->useCart($cart);

        $result = $this->post('checkout', $this->csrf([...$this->validInput(), 'marketing_consent' => '1', 'note' => 'Please ring twice']));

        $order = model(OrderModel::class, false)->where('email', 'jana@example.com')->first();
        $this->assertInstanceOf(Order::class, $order);
        $result->assertRedirectTo((new OrderLinks())->signedUrl($order));
        $this->assertSame($order->public_id, session()->getFlashdata('orderPlaced'));

        $this->assertSame('Please ring twice', $order->note);
        $this->assertSame('1', $order->terms_version);
        $this->assertSame(Locales::default(), $order->locale);
        $this->assertSame(1000 * 2 + 490, $order->total_gross);
        $this->seeInDatabase('carts', ['id' => $cart->id, 'order_id' => $order->id]);
        $this->assertTrue(model(CustomerModel::class, false)->find($order->customer_id)?->hasMarketingConsent());

        $page = $this->withSession(['orderPlaced' => $order->public_id, '__ci_vars' => ['orderPlaced' => 'new']])
            ->get($this->relativeUrl((string) $result->getRedirectUrl()));
        $page->assertOK();
        $page->assertSee(lang('Orders.shop.thanks'));
        $page->assertSee(lang('Orders.payment.details.reference'));

        // Right after ordering: Cart, Checkout, Confirmation, all done, and no payment step.
        $steps = $this->steps((string) $page->response()->getBody());
        $this->assertSame([lang('Cart.steps.cart'), lang('Cart.steps.checkout'), lang('Cart.steps.confirmation')], $steps['labels']);
        $this->assertSame(3, $steps['done']);
        $this->assertStringNotContainsString(lang('Cart.steps.payment'), $steps['html']);
    }

    public function testTheOrderPageShowsNoStepsWhenItIsNotTheThankYouPage(): void
    {
        // No `orderPlaced` flash is set for this request, so it is a later visit to the order page.
        $this->useCart($this->cart());
        $result = $this->post('checkout', $this->csrf($this->validInput()));

        $page = $this->get($this->relativeUrl((string) $result->getRedirectUrl()));

        $page->assertOK();
        $this->assertStringNotContainsString('data-order-steps', (string) $page->response()->getBody());
    }

    public function testTheCartAndTheCheckoutShowTheirOwnStepAsCurrent(): void
    {
        $this->useCart($this->cart());

        $cart = $this->steps((string) $this->get('cart')->response()->getBody());
        $this->assertSame([lang('Cart.steps.cart'), lang('Cart.steps.checkout'), lang('Cart.steps.confirmation')], $cart['labels']);
        $this->assertSame(0, $cart['done']);
        $this->assertStringContainsString('aria-current="step">' . esc(lang('Cart.steps.cart')), $cart['html']);

        $checkout = $this->steps((string) $this->get('checkout')->response()->getBody());
        $this->assertSame(1, $checkout['done']);
        $this->assertStringContainsString('aria-current="step">' . esc(lang('Cart.steps.checkout')), $checkout['html']);
        $this->assertStringNotContainsString(lang('Cart.steps.payment'), $checkout['html']);
    }

    public function testAnOnlinePaymentGoesStraightToTheGateway(): void
    {
        $this->enableOnlineGateway();
        $this->useCart($this->cart());
        $this->gatewayCreates();

        $result = $this->post('checkout', $this->csrf(['payment_method_code' => 'online'] + $this->validInput()));

        $order = model(OrderModel::class, false)->where('email', 'jana@example.com')->first();
        $this->assertInstanceOf(Order::class, $order);
        $result->assertStatus(303);
        $this->assertSame($this->gatewayUrl(), $result->getRedirectUrl());
        $this->assertSame($order->total_gross, $this->gateway->lastData()['price']);
        $this->seeInDatabase('payment_transactions', ['order_id' => $order->id, 'external_id' => $this->transId, 'status' => 'pending']);
    }

    public function testABoostedCheckoutGetsHxRedirectToTheGateway(): void
    {
        $this->enableOnlineGateway();
        $this->useCart($this->cart());
        $this->gatewayCreates();

        $result = $this->withHeaders(['HX-Request' => 'true', 'HX-Boosted' => 'true', 'HX-Current-URL' => site_url('checkout')])
            ->post('checkout', $this->csrf(['payment_method_code' => 'online'] + $this->validInput()));

        $result->assertStatus(200);
        $result->assertHeader('HX-Redirect', $this->gatewayUrl());
    }

    public function testWhenTheGatewayIsDownTheOrderPageOffersToPayAgain(): void
    {
        $this->enableOnlineGateway();
        $this->useCart($this->cart());
        $this->gateway->failWith('timeout');

        $result = $this->post('checkout', $this->csrf(['payment_method_code' => 'online'] + $this->validInput()));

        $order = model(OrderModel::class, false)->where('email', 'jana@example.com')->first();
        $this->assertInstanceOf(Order::class, $order);
        $result->assertRedirectTo((new OrderLinks())->signedUrl($order));
        $this->assertSame(lang('Orders.online.gatewayError'), session()->getFlashdata('error'));

        // An online payment still to be made: Payment is the current step, Confirmation is to come.
        $page = $this->withSession(['orderPlaced' => $order->public_id, '__ci_vars' => ['orderPlaced' => 'new']])
            ->get($this->relativeUrl((string) $result->getRedirectUrl()));
        $steps = $this->steps((string) $page->response()->getBody());
        $this->assertSame([lang('Cart.steps.cart'), lang('Cart.steps.checkout'), lang('Cart.steps.payment'), lang('Cart.steps.confirmation')], $steps['labels']);
        $this->assertSame(2, $steps['done']);
        $this->assertStringContainsString('aria-current="step">' . esc(lang('Cart.steps.payment')), $steps['html']);
    }

    public function testAVatPayerSeesPricesWithVat(): void
    {
        $this->sellerIsVatPayer();
        $this->useCart($this->cart());

        $result = $this->get('checkout');

        $result->assertOK();
        $result->assertSee(lang('Checkout.totalHint'));
        $result->assertDontSee(lang('Checkout.totalHintNoVat'));
    }

    public function testANonVatPayerOrdersWithoutVat(): void
    {
        $this->sellerIsVatPayer(false);
        $cart = $this->cart();
        $this->useCart($cart);

        $form = $this->get('checkout');
        $form->assertOK();
        $form->assertSee(lang('Checkout.totalHintNoVat'));
        $form->assertDontSee(lang('Checkout.totalHint'));

        $this->post('checkout', $this->csrf($this->validInput()));

        $order = model(OrderModel::class, false)->where('email', 'jana@example.com')->first();
        $this->assertInstanceOf(Order::class, $order);
        $this->assertFalse($order->sellerIsVatPayer());
        $this->assertSame(1000 * 2 + 490, $order->total_gross);
        $this->assertSame(0, $order->total_vat);
        $this->assertSame([], $order->vat_breakdown);
    }

    public function testTheTermsLinkPointsAtThePublishedTermsPage(): void
    {
        $this->useCart($this->cart());

        $result = $this->get('checkout');

        $terms = (int) $this->grabFromDatabase('pages', 'id', ['code' => 'terms']);
        $slug  = (string) $this->grabFromDatabase('page_translations', 'slug', ['page_id' => $terms, 'locale' => Locales::default()]);
        $this->assertStringContainsString('href="' . route_to('page', $slug) . '"', html_entity_decode((string) $result->response()->getBody()));
    }

    public function testLinksThePrivacyWithdrawalAndComplaintsPagesForInformation(): void
    {
        $this->useCart($this->cart());

        $body = html_entity_decode((string) $this->get('checkout')->response()->getBody());

        $this->assertStringContainsString('data-checkout-info-links', $body);

        foreach (['privacy', 'withdrawal', 'complaints'] as $code) {
            $page = (int) $this->grabFromDatabase('pages', 'id', ['code' => $code]);
            $slug = (string) $this->grabFromDatabase('page_translations', 'slug', ['page_id' => $page, 'locale' => Locales::default()]);
            $this->assertStringContainsString('href="' . route_to('page', $slug) . '"', $body, $code);
        }
    }

    public function testLeavesOutAnInformationPageThatIsNotPublished(): void
    {
        db_connect()->table('pages')->where('code', 'complaints')->update(['is_published' => 0]);
        $this->useCart($this->cart());

        $body = html_entity_decode((string) $this->get('checkout')->response()->getBody());

        $page = (int) $this->grabFromDatabase('pages', 'id', ['code' => 'complaints']);
        $slug = (string) $this->grabFromDatabase('page_translations', 'slug', ['page_id' => $page, 'locale' => Locales::default()]);
        $this->assertStringNotContainsString('href="' . route_to('page', $slug) . '"', $body);
        $this->assertStringContainsString('data-checkout-info-links', $body);
    }

    public function testWithoutPublishedTermsNobodyCanOrder(): void
    {
        db_connect()->table('pages')->where('code', 'terms')->update(['is_published' => 0]);
        $this->useCart($this->cart());

        $this->get('checkout')->assertSee(lang('Checkout.errors.termsUnavailable'));

        $result = $this->post('checkout', $this->csrf($this->validInput()));

        $result->assertRedirectTo(url_to('checkout'));
        $this->assertSame(['terms' => lang('Checkout.errors.termsUnavailable')], session()->getFlashdata('errors'));
        $this->seeNumRecords(0, 'orders', []);
    }

    public function testResubmittingGoesToTheSameOrder(): void
    {
        $this->useCart($this->cart());

        $first  = $this->post('checkout', $this->csrf($this->validInput()));
        $second = $this->post('checkout', $this->csrf($this->validInput()));

        $this->seeNumRecords(1, 'orders', []);
        $this->assertSame($first->getRedirectUrl(), $second->getRedirectUrl());
        $this->assertSame($first->getRedirectUrl(), $this->get('checkout')->getRedirectUrl());
    }

    public function testCompanyPurchase(): void
    {
        $this->useCart($this->cart());

        $this->post('checkout', $this->csrf([
            ...$this->validInput(),
            'is_company'   => '1',
            'company_name' => 'Demo Ltd',
            'company_id'   => '12345678',
            'tax_id'       => '2023456789',
            'vat_id'       => 'sk2023456789',
        ]));

        $order = model(OrderModel::class, false)->first();
        $this->assertInstanceOf(Order::class, $order);
        $this->assertSame('Demo Ltd', $order->billing_address['company']);
        $this->assertSame('SK2023456789', $order->billing_address['vat_id']);
    }

    public function testSeparateShippingAddress(): void
    {
        $this->useCart($this->cart());

        $this->post('checkout', $this->csrf([
            ...$this->validInput(),
            'ship_to_billing'       => '',
            'shipping_name'         => 'Peter Novák',
            'shipping_street'       => 'Long Street 5',
            'shipping_city'         => 'Riverside',
            'shipping_zip'          => '23456',
            'shipping_country_code' => 'sk',
        ]));

        $order = model(OrderModel::class, false)->first();
        $this->assertInstanceOf(Order::class, $order);
        $this->assertSame('Long Street 5', $order->shipping_address['street'] ?? null);
        $this->assertSame('Main Street 1', $order->billing_address['street']);
    }

    public function testPrefillsTheSignedInCustomer(): void
    {
        $user = $this->makeUser();
        model(CustomerModel::class, false)->insert(['email' => 'account@example.com', 'user_id' => $user->id, 'first_name' => 'Zuzana', 'phone' => '+1 202 555 0112']);
        $cart = $this->cart();
        db_connect()->table('carts')->where('id', $cart->id)->update(['user_id' => $user->id]);

        $result = $this->actingAs($user)->get('checkout');

        $result->assertOK();
        $result->assertSee('account@example.com');
        $result->assertSee('Zuzana');
        $result->assertDontSee(lang('Checkout.haveAccount'));
    }

    public function testPostIsRateLimitedPerAddress(): void
    {
        $this->useCart($this->cart());
        $limit = config(CheckoutConfig::class)->attemptsPerMinute;

        for ($i = 0; $i < $limit; $i++) {
            $this->post('checkout', $this->csrf(['terms' => '']))->assertRedirect();
        }

        $this->post('checkout', $this->csrf(['terms' => '']))->assertStatus(429);
    }

    /**
     * The seller's country and the countries of Config\Checkout, pinned so
     * the test does not depend on the installation it runs in.
     *
     * @param list<string> $offered
     */
    private function shopCountries(string $home, array $offered): void
    {
        service('settings')->set('Seller.countryCode', $home);

        $config                 = config(CheckoutConfig::class);
        $config->countries      = $offered;
        $config->defaultCountry = '';
    }

    private function cart(): Cart
    {
        return $this->cartWith([$this->makeVariant('A-1', 1000) => 2]);
    }

    private function useCart(Cart $cart): void
    {
        $this->cookies = ['cart' => $cart->public_id];
    }

    /**
     * @return array<string, string>
     */
    private function validInput(): array
    {
        return [
            'email'                => 'Jana@Example.com',
            'phone'                => '+1 202 555 0123',
            'first_name'           => 'Jana',
            'last_name'            => 'Nováková',
            'billing_street'       => 'Main Street 1',
            'billing_city'         => 'Springfield',
            'billing_zip'          => '12345',
            'billing_country_code' => 'SK',
            'ship_to_billing'      => '1',
            'shipping_method_code' => 'courier',
            'payment_method_code'  => 'bank_transfer',
            'terms'                => '1',
        ];
    }

    /**
     * The order steps of a page: the labels, the number done (✓) and the markup.
     *
     * @return array{labels: list<string>, done: int, html: string}
     */
    private function steps(string $body): array
    {
        $start = (int) strpos($body, 'data-order-steps');
        $html  = substr($body, $start, (int) strpos($body, '</nav>', $start) - $start);
        preg_match_all('/<li[^>]*>(.*?)<\/li>/s', $html, $items);
        $labels = array_map(static fn (string $item): string => trim(html_entity_decode(str_replace(['✓', '(' . lang('Cart.steps.done') . ')', '(' . lang('Cart.steps.todo') . ')'], '', strip_tags($item)))), $items[1]);

        return ['labels' => $labels, 'done' => substr_count($html, '✓'), 'html' => $html];
    }

    /**
     * @param array<string, string> $data
     *
     * @return array<string, string>
     */
    private function csrf(array $data): array
    {
        return $data + [csrf_token() => csrf_hash()];
    }

    /**
     * A country's name in the shop's default language, as the form shows it.
     */
    private static function country(string $code): string
    {
        return (string) Locale::getDisplayRegion('-' . $code, Locales::default());
    }
}
