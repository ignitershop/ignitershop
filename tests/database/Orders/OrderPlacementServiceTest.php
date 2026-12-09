<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use Config\Database;
use IgniterShop\Account\Services\AccountService;
use IgniterShop\Cart\Data\CartTotals;
use IgniterShop\Cart\Libraries\CartLineReader;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\Payment;
use IgniterShop\Orders\Exceptions\CartAlreadyOrderedException;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\PaymentModel;
use IgniterShop\Orders\Services\CustomerOrders;
use IgniterShop\Orders\Services\OrderPlacementService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use PHPUnit\Framework\Assert;
use Tests\Support\Settings\VatModeFixtures;

/**
 * @internal
 */
final class OrderPlacementServiceTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;
    use VatModeFixtures;

    protected array $testsWithoutTransaction = [
        'testStockTakenMeanwhileFailsTheWholeOrder',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->sellerIsVatPayer();
        Time::setTestNow('2026-11-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $this->forgetVatMode();

        parent::tearDown();
    }

    public function testPlacesOrderWithTheTotalsOfCartCalculator(): void
    {
        $standard = $this->makeVariant('STD-1', 1490);
        $reduced  = $this->makeVariant('RED-1', 1199, [], 'reduced');
        $cart     = $this->cartWith([$standard => 2, $reduced => 1]);
        $expected = (new CartCalculator())->calculateLines((new CartLineReader())->read($cart->id, Locales::default()), 'courier', 'bank_transfer', null, 'SK');

        $order = (new OrderPlacementService())->place($cart, $this->checkoutData());

        $this->assertSame('2026000001', $order->number);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $order->public_id);
        $this->assertSame('pending', $order->status);
        $this->assertSame('pending', $order->payment_status);
        $this->assertTotalsEqual($expected, $order);
        $this->assertSame(1490 * 2 + 1199 + 490, $order->total_gross);
        $this->assertSame('jana@example.com', $order->email);
        $this->assertSame(Locales::default(), $order->locale);
        $this->assertSame('2026-11-19', $order->terms_version);
        $this->assertSame('2026-11-20 10:00:00', $order->terms_accepted_at->toDateTimeString());
        $this->assertSame('203.0.113.7', $order->ip_address);
        $this->assertSame(lang('Shipping.seed.courier.name'), $order->shipping_method_name);
        $this->assertSame('courier', $order->shipping_method_code);
        $this->assertSame('Main Street 1', $order->billing_address['street']);
        $this->assertSame('+1 202 555 0123', $order->billing_address['phone']);
        $this->assertSame('SK', $order->shipping_address['country_code'] ?? null);

        $items = model(OrderItemModel::class, false)->forOrder($order->id);
        $this->assertCount(2, $items);
        $this->assertSame(['STD-1', 'Produkt STD-1', 1490, 2, '23.00', 2980], [$items[0]->sku, $items[0]->name, $items[0]->unit_price_gross, $items[0]->quantity, $items[0]->vat_rate, $items[0]->line_total_gross]);
        $this->assertSame($expected->lines[0]->lineVat, $items[0]->line_vat);
        $this->assertSame('19.00', $items[1]->vat_rate);
        $this->assertTrue($order->sellerIsVatPayer());
        $this->seeInDatabase('orders', ['id' => $order->id, 'seller_vat_payer' => 1]);
        // The order keeps the currency it was placed in
        $this->seeInDatabase('orders', ['id' => $order->id, 'currency' => 'EUR']);

        $this->seeInDatabase('order_status_history', ['order_id' => $order->id, 'from_status' => null, 'to_status' => 'pending']);
        $this->seeInDatabase('carts', ['id' => $cart->id, 'order_id' => $order->id, 'customer_id' => $order->customer_id]);
        $this->seeInDatabase('customers', ['id' => $order->customer_id, 'email' => 'jana@example.com', 'first_name' => 'Jana', 'marketing_consent_at' => null]);

        $payment = model(PaymentModel::class, false)->firstPayment($order->id);
        $this->assertInstanceOf(Payment::class, $payment);
        $this->assertSame(['bank_transfer', 'payment', 'pending', $order->total_gross], [$payment->payment_method_code, $payment->type, $payment->status, $payment->amount]);
        $this->assertSame('2026000001', $payment->instructions()['details']['reference'] ?? null);
    }

    public function testANonVatPayerOrderHasTheSameTotalsWithoutVat(): void
    {
        $this->sellerIsVatPayer(false);

        $standard = $this->makeVariant('STD-1', 1490);
        $reduced  = $this->makeVariant('RED-1', 1199, [], 'reduced');
        $order    = $this->placeOrder([$standard => 2, $reduced => 1], ['paymentMethodCode' => 'cash_on_delivery']);

        $this->assertFalse($order->sellerIsVatPayer());
        $this->seeInDatabase('orders', ['id' => $order->id, 'seller_vat_payer' => 0, 'total_vat' => 0]);
        $this->assertSame(1490 * 2 + 1199, $order->subtotal_gross);
        $this->assertSame(1490 * 2 + 1199 + 490 + 150, $order->total_gross);
        $this->assertSame(0, $order->total_vat);
        $this->assertSame([], $order->vat_breakdown);

        foreach (model(OrderItemModel::class, false)->forOrder($order->id) as $item) {
            $this->assertNull($item->vat_rate);
            $this->assertSame(0, $item->line_vat);
        }
    }

    public function testTheOrderKeepsItsVatModeWhenTheSettingChanges(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $this->sellerIsVatPayer(false);
        $withoutVat = $this->placeOrder([$variantId => 1]);

        $this->sellerIsVatPayer();
        $withVat = $this->placeOrder([$variantId => 1], ['email' => 'someone@example.com']);

        $this->sellerIsVatPayer(false);

        $reload = static function (int $id): Order {
            $order = model(OrderModel::class, false)->find($id);
            Assert::assertInstanceOf(Order::class, $order);

            return $order;
        };

        $this->assertFalse($reload($withoutVat->id)->sellerIsVatPayer());
        $this->assertTrue($reload($withVat->id)->sellerIsVatPayer());
        $this->assertGreaterThan(0, $reload($withVat->id)->total_vat);

        $this->sellerIsVatPayer();
        $this->assertFalse($reload($withoutVat->id)->sellerIsVatPayer());
        $this->assertSame(0, $reload($withoutVat->id)->total_vat);
    }

    public function testNumbersFollowEachOther(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $first  = $this->placeOrder([$variantId => 1]);
        $second = $this->placeOrder([$variantId => 1], ['email' => 'someone@example.com']);

        $this->assertSame('2026000001', $first->number);
        $this->assertSame('2026000002', $second->number);
    }

    public function testUsesLivePricesNotWhatTheCartSawEarlier(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $cart      = $this->cartWith([$variantId => 1]);

        (new ProductService())->changePrice($variantId, 1500);

        $order = (new OrderPlacementService())->place($cart, $this->checkoutData(['shippingMethodCode' => 'pickup']));

        $this->assertSame(1500, $order->subtotal_gross);
        $this->assertSame(1500, $order->total_gross);
        $this->assertSame(0, $order->shipping_gross);
    }

    public function testPickupKeepsNoShippingAddress(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $order = $this->placeOrder([$variantId => 1], ['shippingMethodCode' => 'pickup', 'shippingAddress' => null]);

        $this->assertNull($order->shipping_address);
        $this->assertSame(0, $order->shipping_gross);
        $this->assertSame(1000, $order->total_gross);
    }

    public function testCashOnDeliveryAddsItsFee(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $order = $this->placeOrder([$variantId => 1], ['paymentMethodCode' => 'cash_on_delivery']);

        $this->assertSame(150, $order->payment_fee_gross);
        $this->assertSame(1000 + 490 + 150, $order->total_gross);
        $this->assertSame(1640, array_sum(array_column($order->vat_breakdown, 'gross')));
    }

    public function testRefusesAPaymentMethodNotAllowedWithTheShippingMethod(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        // Seeded rule: no cash on delivery with a personal pickup.
        $this->assertRefused(
            fn () => $this->placeOrder([$variantId => 1], ['shippingMethodCode' => 'pickup', 'paymentMethodCode' => 'cash_on_delivery', 'shippingAddress' => null]),
            'payment_method_code',
        );
        $this->dontSeeInDatabase('orders', ['payment_method_code' => 'cash_on_delivery']);
    }

    public function testRefusesAnEmptyCart(): void
    {
        $this->assertRefused(fn () => (new OrderPlacementService())->place($this->cartWith([]), $this->checkoutData()), 'cart');
    }

    public function testRefusesUnavailableLines(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $cart      = $this->cartWith([$variantId => 1]);
        $productId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $variantId]);
        model(ProductModel::class, false)->update($productId, ['status' => 'draft']);

        $this->assertRefused(fn () => (new OrderPlacementService())->place($cart, $this->checkoutData()), 'cart');
    }

    public function testRefusesUnknownShippingAndPaymentMethods(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $this->assertRefused(fn () => $this->placeOrder([$variantId => 1], ['shippingMethodCode' => 'teleport']), 'shipping_method_code');
        $this->assertRefused(fn () => $this->placeOrder([$variantId => 1], ['paymentMethodCode' => 'barter']), 'payment_method_code');
    }

    public function testRefusesCourierToACountryItDoesNotShipTo(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $abroad    = ['name' => 'Jana', 'street' => 'Ulica 1', 'city' => 'Praha', 'zip' => '110 00', 'country_code' => 'CZ'];

        $this->assertRefused(fn () => $this->placeOrder([$variantId => 1], ['shippingAddress' => $abroad]), 'shipping_method_code');
    }

    public function testRefusesCourierWithoutAShippingAddress(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $this->assertRefused(fn () => $this->placeOrder([$variantId => 1], ['shippingAddress' => null]), 'shipping_address');
    }

    public function testRefusesWhenTermsWereNotAccepted(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $this->assertRefused(fn () => $this->placeOrder([$variantId => 1], ['termsAccepted' => false]), 'terms');
    }

    public function testACartIsOrderedOnlyOnce(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $cart      = $this->cartWith([$variantId => 1]);
        $order     = (new OrderPlacementService())->place($cart, $this->checkoutData());

        // $cart is the copy loaded before the first order: the lock finds it ordered
        try {
            (new OrderPlacementService())->place($cart, $this->checkoutData());
            $this->fail('A second order was placed for the same cart.');
        } catch (CartAlreadyOrderedException $e) {
            $this->assertSame($order->id, $e->orderId);
        }

        $this->seeNumRecords(1, 'orders', []);
    }

    public function testTakesTrackedStockOnly(): void
    {
        $tracked   = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $backorder = $this->makeVariant('B-1', 1000, ['track_stock' => 1, 'allow_backorder' => 1, 'stock_on_hand' => 1]);
        $untracked = $this->makeVariant('U-1', 1000, ['track_stock' => 0, 'stock_on_hand' => 5]);

        $order = $this->placeOrder([$tracked => 2, $backorder => 3, $untracked => 4]);

        $this->seeInDatabase('product_variants', ['id' => $tracked, 'stock_on_hand' => 3]);
        $this->seeInDatabase('product_variants', ['id' => $backorder, 'stock_on_hand' => -2]);
        $this->seeInDatabase('product_variants', ['id' => $untracked, 'stock_on_hand' => 5]);
        $this->seeInDatabase('order_items', ['order_id' => $order->id, 'variant_id' => $tracked, 'stock_deducted' => 1]);
        $this->seeInDatabase('order_items', ['order_id' => $order->id, 'variant_id' => $untracked, 'stock_deducted' => 0]);
    }

    public function testTakingStockRecordsAMovementPerLine(): void
    {
        $tracked   = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $untracked = $this->makeVariant('U-1', 1000, ['track_stock' => 0, 'stock_on_hand' => 5]);

        $order = $this->placeOrder([$tracked => 2, $untracked => 1]);

        $this->seeInDatabase('stock_movements', [
            'variant_id'      => $tracked,
            'change'          => -2,
            'stock_after'     => 3,
            'reason'          => 'order',
            'reference_type'  => 'order',
            'reference_id'    => $order->id,
            'reference_label' => $order->number,
        ]);
        $this->dontSeeInDatabase('stock_movements', ['variant_id' => $untracked, 'reason' => 'order']);
    }

    public function testAMadeToOrderVariantSellsWithoutStockAndKeepsIt(): void
    {
        $variantId = $this->makeVariant('M-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 0, 'availability' => 'made_to_order', 'lead_time_days' => 10]);

        $order = $this->placeOrder([$variantId => 3]);

        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 0]);
        $this->seeInDatabase('order_items', ['order_id' => $order->id, 'variant_id' => $variantId, 'quantity' => 3, 'stock_deducted' => 0]);
        $this->dontSeeInDatabase('stock_movements', ['variant_id' => $variantId]);
    }

    public function testRefusesMoreThanIsInStock(): void
    {
        $variantId = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $cart      = $this->cartWith([$variantId => 3]);
        db_connect()->table('product_variants')->where('id', $variantId)->update(['stock_on_hand' => 2]);

        $this->assertRefused(fn () => (new OrderPlacementService())->place($cart, $this->checkoutData()), 'cart');
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 2]);
    }

    /**
     * Someone else buys the last pieces between reading the cart and taking
     * the stock: the guarded update finds nothing and the whole order,
     * its number and its customer, is rolled back.
     */
    public function testStockTakenMeanwhileFailsTheWholeOrder(): void
    {
        $plenty    = $this->makeVariant('P-1', 500, ['track_stock' => 1, 'stock_on_hand' => 10]);
        $variantId = $this->makeVariant('T-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $cart      = $this->cartWith([$plenty => 1, $variantId => 3]);

        $reader = new class () extends CartLineReader {
            public int $variantId = 0;

            public function read(int $cartId, string $locale): array
            {
                $lines = parent::read($cartId, $locale);
                // another buyer, on their own connection
                Database::connect('tests', false)->table('product_variants')->where('id', $this->variantId)->update(['stock_on_hand' => 1]);

                return $lines;
            }
        };
        $reader->variantId = $variantId;

        try {
            (new OrderPlacementService(reader: $reader))->place($cart, $this->checkoutData());
            $this->fail('The order was placed without stock.');
        } catch (OrderException $e) {
            $this->assertArrayHasKey('cart', $e->getErrors());
            $this->assertStringContainsString('Produkt T-1', $e->getErrors()['cart']);
        }

        $this->seeNumRecords(0, 'orders', []);
        $this->seeNumRecords(0, 'customers', []);
        $this->seeInDatabase('product_variants', ['id' => $plenty, 'stock_on_hand' => 10]);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 1]);
        $this->seeInDatabase('carts', ['id' => $cart->id, 'order_id' => null]);
        $this->dontSeeInDatabase('sequences', ['name' => 'orders', 'last_value >' => 0]);
        // The movement of the line that fitted is rolled back with the order
        $this->dontSeeInDatabase('stock_movements', ['reason' => 'order']);
    }

    public function testSnapshotSurvivesProductEditsAndDeletes(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $order     = $this->placeOrder([$variantId => 2]);
        $productId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $variantId]);

        (new ProductService())->changePrice($variantId, 9900);
        (new ProductService())->saveTranslation($productId, Locales::default(), ['name' => 'Nový názov']);
        db_connect()->table('product_variants')->where('id', $variantId)->delete();

        $items = model(OrderItemModel::class, false)->forOrder($order->id);
        $this->assertCount(1, $items);
        $this->assertNull($items[0]->variant_id);
        $this->assertSame(['A-1', 'Produkt A-1', 1000, 2000], [$items[0]->sku, $items[0]->name, $items[0]->unit_price_gross, $items[0]->line_total_gross]);
        $this->seeInDatabase('orders', ['id' => $order->id, 'total_gross' => 2490]);
    }

    public function testSnapshotsNamesInTheOrderLocale(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $order = $this->placeOrder([$variantId => 1], ['locale' => Locales::second()]);

        $this->assertSame(Locales::second(), $order->locale);
        $this->seeInDatabase('order_items', ['order_id' => $order->id, 'name' => 'Product A-1']);
    }

    public function testReusesTheCustomerOfTheEmailWithoutRecordingConsent(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $first     = $this->placeOrder([$variantId => 1]);

        $second = $this->placeOrder([$variantId => 1], ['email' => ' JANA@example.com ', 'marketingConsent' => true]);

        $this->assertSame($first->customer_id, $second->customer_id);
        $this->seeNumRecords(1, 'customers', []);
        $this->seeInDatabase('customers', ['id' => $second->customer_id, 'marketing_consent_at' => null]);
    }

    public function testANewCustomerGetsTheConsentOfTheirOrder(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $order = $this->placeOrder([$variantId => 1], ['marketingConsent' => true]);

        $this->assertTrue(model(CustomerModel::class, false)->find($order->customer_id)?->hasMarketingConsent());
    }

    public function testAGuestCannotGiveConsentForSomeoneElsesAccount(): void
    {
        $variantId  = $this->makeVariant('A-1', 1000);
        $user       = $this->makeUser();
        $customerId = model(CustomerModel::class, false)->insert(['email' => 'jana@example.com', 'user_id' => $user->id]);

        $order = $this->placeOrder([$variantId => 1], ['marketingConsent' => true]);

        $this->assertNotSame((int) $customerId, $order->customer_id);
        $this->seeInDatabase('customers', ['id' => $customerId, 'marketing_consent_at' => null]);
        $this->seeInDatabase('customers', ['id' => $order->customer_id, 'marketing_consent_at' => null]);
    }

    public function testAGuestOrderWithAnAccountsEmailStaysOutOfTheAccount(): void
    {
        $variantId  = $this->makeVariant('A-1', 1000);
        $user       = $this->makeUser();
        $customerId = (int) model(CustomerModel::class, false)->insert(['email' => 'jana@example.com', 'user_id' => $user->id]);

        $first  = $this->placeOrder([$variantId => 1]);
        $second = $this->placeOrder([$variantId => 1], ['email' => ' JANA@example.com ']);

        // A guest customer of its own, reused by the next guest order.
        $this->assertNotSame($customerId, $first->customer_id);
        $this->assertSame($first->customer_id, $second->customer_id);
        $this->assertNull($first->user_id);
        $this->seeInDatabase('customers', ['id' => $first->customer_id, 'email' => 'jana@example.com', 'user_id' => null]);
        $this->seeNumRecords(2, 'customers', []);

        $account = model(CustomerModel::class, false)->find($customerId);
        $this->assertInstanceOf(Customer::class, $account);
        $this->assertSame([], (new CustomerOrders())->all($customerId, (int) $user->id));
        $this->assertSame([], (new AccountService())->allOrders($account, $user));
        $this->assertNull((new AccountService())->findOrder($account, $user, $first->public_id));
    }

    public function testASignedInOrderLandsInTheAccount(): void
    {
        $variantId  = $this->makeVariant('A-1', 1000);
        $user       = $this->makeUser();
        $customerId = (int) model(CustomerModel::class, false)->insert(['email' => 'jana@example.com', 'user_id' => $user->id]);

        $order = $this->placeOrder([$variantId => 1], ['userId' => (int) $user->id]);

        $this->assertSame($customerId, $order->customer_id);
        $orders = array_map(static fn (Order $order): int => (int) $order->id, (new CustomerOrders())->all($customerId, (int) $user->id));
        $this->assertSame([(int) $order->id], $orders);
    }

    public function testASignedInUserGivesConsentForTheirOwnCustomer(): void
    {
        $variantId  = $this->makeVariant('A-1', 1000);
        $user       = $this->makeUser();
        $customerId = model(CustomerModel::class, false)->insert(['email' => 'account@example.com', 'user_id' => $user->id]);

        $this->placeOrder([$variantId => 1], ['userId' => (int) $user->id, 'marketingConsent' => true]);

        $this->assertTrue(model(CustomerModel::class, false)->find($customerId)?->hasMarketingConsent());
    }

    public function testSignedInUserGetsTheirOwnCustomer(): void
    {
        $variantId  = $this->makeVariant('A-1', 1000);
        $user       = $this->makeUser();
        $customerId = model(CustomerModel::class, false)->insert(['email' => 'account@example.com', 'user_id' => $user->id]);

        $order = $this->placeOrder([$variantId => 1], ['userId' => (int) $user->id, 'email' => 'other@example.com']);

        $this->assertSame((int) $customerId, $order->customer_id);
        $this->assertSame((int) $user->id, $order->user_id);
        $this->assertSame('other@example.com', $order->email);
    }

    public function testCompanyDetailsGoOnTheBillingAddress(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $order = $this->placeOrder([$variantId => 1], ['companyName' => 'Demo Ltd', 'companyId' => '12345678', 'vatId' => 'SK1234567890']);

        $this->assertSame('Demo Ltd', $order->billing_address['company']);
        $this->assertSame('12345678', $order->billing_address['company_id']);
        $this->assertSame('SK1234567890', $order->billing_address['vat_id']);
        $this->seeInDatabase('customers', ['id' => $order->customer_id, 'company_id' => '12345678']);
    }

    public function testRefusesInvalidCompanyDetailsOfANewCustomer(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);

        $this->assertRefused(fn () => $this->placeOrder([$variantId => 1], ['companyId' => '1']), 'company_id');
    }

    public function testFiresOrderPlacedAndQueuesTheConfirmation(): void
    {
        $variantId = $this->makeVariant('A-1', 1000);
        $fired     = [];
        $listener  = static function (Order $order) use (&$fired): void {
            $fired[] = $order->number;
        };
        Events::on('order.placed', $listener);

        try {
            $order = $this->placeOrder([$variantId => 1]);
        } finally {
            Events::removeListener('order.placed', $listener);
        }

        $this->assertSame([$order->number], $fired);

        $payload = json_decode((string) $this->grabFromDatabase('queue_jobs', 'payload', ['queue' => 'emails']), true);
        $this->assertSame('order-mail', $payload['job'] ?? null);
        $this->assertSame(['order_id' => $order->id, 'mail' => 'confirmation'], $payload['data'] ?? null);
    }

    private function assertTotalsEqual(CartTotals $expected, Order $order): void
    {
        $this->assertSame(
            [$expected->subtotalGross, $expected->shippingGross, $expected->paymentFeeGross, $expected->discountGross, $expected->totalGross, $expected->totalVat, self::sortedKeys($expected->vatBreakdownArray())],
            [$order->subtotal_gross, $order->shipping_gross, $order->payment_fee_gross, $order->discount_gross, $order->total_gross, $order->total_vat, self::sortedKeys($order->vat_breakdown ?? [])],
        );
    }

    /**
     * @param callable(): mixed $place
     */
    private function assertRefused(callable $place, string $field): void
    {
        try {
            $place();
            $this->fail('The order was placed.');
        } catch (OrderException $e) {
            $this->assertArrayHasKey($field, $e->getErrors());
        }

        $this->seeNumRecords(0, 'orders', ['email' => 'jana@example.com', 'placed_at >' => '2000-01-01']);
        $this->assertNotNull(model(CartModel::class, false)->where('order_id')->first());
    }
}
