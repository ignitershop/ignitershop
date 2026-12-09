<?php

declare(strict_types=1);

namespace Tests\Feature\Checkout;

use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Exceptions\CartException;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Pages\Database\Seeds\LegalPagesSeeder;
use IgniterShop\Shipping\Data\PickupPoint;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use Tests\Support\Shipping\FakeCarrier;
use Tests\Support\Shipping\FakeCarrierFixtures;

/**
 * The checkout's pickup point step with any carrier: the carrier's
 * picker, checkout/pickup-point, and placement without a point.
 *
 * @internal
 */
final class PickupPointStepTest extends DatabaseTestCase
{
    use CartFixtures;
    use FakeCarrierFixtures;
    use FeatureTestTrait {
        populateGlobals as private populateRequestGlobals;
    }
    use OrderFixtures;
    use SignsUrls;

    /**
     * @var array<string, string>
     */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->seedShop();
        $this->seed(LegalPagesSeeder::class);
        $this->setUpFakeCarrier();
        $this->withCartCookie(null);
        $this->useSigningKey();
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');
    }

    protected function tearDown(): void
    {
        $this->tearDownFakeCarrier();
        $this->restoreSigningKey();
        Services::resetSingle('cache');
        Services::resetSingle('throttler');

        parent::tearDown();
    }

    /**
     * @param array<array-key, mixed>|null $params
     */
    protected function populateGlobals(string $name, IncomingRequest $request, ?array $params = null): IncomingRequest
    {
        $request = $this->populateRequestGlobals($name, $request, $params);
        $request->setGlobal('cookie', $this->cookies);

        return $request;
    }

    public function testTheMethodsCarrierRendersThePicker(): void
    {
        $this->useCart($this->pickupCart());

        $result = $this->get('checkout');

        $result->assertOK();
        $result->assertSee('data-pickup-point-picker');
        $result->assertSee(lang('Checkout.pickupPoint.title', ['Fake Express']));
        $result->assertSee(lang('Checkout.pickupPoint.none'));
        $result->assertSee('data-fake-picker data-url="' . url_to('checkout-pickup-point') . '" data-chosen="0"');
    }

    public function testNoStepForAMethodWithoutPickupPoints(): void
    {
        $this->useCart((new CartService())->setShippingMethod($this->cartWith([$this->makeVariant('A-1', 1000) => 1]), 'fake_home'));

        $this->get('checkout')->assertDontSee('data-pickup-point-picker');
    }

    public function testThePointTheCarrierAcceptsIsStored(): void
    {
        $cart = $this->pickupCart();
        $this->useCart($cart);

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/pickup-point', $this->csrf(['pickup' => ['code' => 'B7', 'name' => '<b>forged</b>', 'Bad Key' => 'x']]));

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringNotContainsString('<html', $body);
        $this->assertStringContainsString('data-pickup-point-chosen', $body);
        $this->assertStringContainsString('Fake point B7', $body);
        $this->assertStringNotContainsString('forged', $body);
        $this->assertStringContainsString('data-chosen="1"', $body);
        $this->assertStringContainsString('hx-swap-oob="outerHTML:input[name=', $body);

        $fresh = model(CartModel::class, false)->find($cart->id);
        $this->assertInstanceOf(Cart::class, $fresh);
        $point = $fresh->pickupPoint();
        $this->assertInstanceOf(PickupPoint::class, $point);
        $this->assertSame('fake', $point->carrier);
        $this->assertSame('B7', $point->id);
        $this->assertSame(PickupPoint::TYPE_BOX, $point->type);
        $this->assertSame('LB7', $point->meta('locker'));
        $this->assertSame('fake_pickup', $fresh->pickupPointMethodCode());
    }

    public function testThePointTheCarrierRefusesIsNotStored(): void
    {
        $cart = $this->pickupCart();
        $this->useCart($cart);
        FakeCarrier::$refusePoints = 'This box is full.';

        $result = $this->withHeaders(['HX-Request' => 'true'])
            ->post('checkout/pickup-point', $this->csrf(['pickup' => ['code' => 'B7']]));

        $result->assertOK();
        $result->assertSee('This box is full.');
        $this->seeInDatabase('carts', ['id' => $cart->id, 'pickup_point' => null]);
    }

    public function testAMethodWithoutPickupPointsTakesNone(): void
    {
        $cart = (new CartService())->setShippingMethod($this->cartWith([$this->makeVariant('A-1', 1000) => 1]), 'fake_home');
        $this->useCart($cart);

        $this->post('checkout/pickup-point', $this->csrf(['pickup' => ['code' => 'B7']]))->assertRedirectTo(url_to('checkout'));

        $errors = session()->getFlashdata('errors');
        $this->assertIsArray($errors);
        $this->assertSame(lang('Cart.errors.pickupPoint'), $errors['pickup_point'] ?? null);
        $this->seeInDatabase('carts', ['id' => $cart->id, 'pickup_point' => null]);
    }

    public function testPlacingAnOrderNeedsAPointOfTheMethodsCarrier(): void
    {
        $cart = $this->pickupCart();
        $this->useCart($cart);

        $this->post('checkout', $this->csrf($this->validInput()))->assertRedirectTo(url_to('checkout'));
        $errors = session()->getFlashdata('errors');
        $this->assertIsArray($errors);
        $this->assertSame(lang('Orders.errors.pickupPoint'), $errors['pickup_point'] ?? null);
        $this->seeNumRecords(0, 'orders', []);

        // A point of another carrier is refused on the cart already.
        try {
            (new CartService())->setPickupPoint($cart, new PickupPoint('other', 'X1', 'Other', '', 'Springfield', '12345', 'SK'));
            $this->fail('A point of another carrier was stored.');
        } catch (CartException) {
        }

        (new CartService())->setPickupPoint($cart, $this->fakePoint('C3'));

        $this->post('checkout', $this->csrf($this->validInput()))->assertRedirect();
        $this->seeNumRecords(1, 'orders', []);
        $snapshot = json_decode((string) $this->grabFromDatabase('orders', 'pickup_point', ['shipping_method_code' => 'fake_pickup']), true);
        $this->assertIsArray($snapshot);
        $this->assertSame('fake', $snapshot['carrier']);
        $this->assertSame('C3', $snapshot['id']);
        $this->assertSame(['locker' => 'LC3'], $snapshot['meta']);
        $this->assertArrayNotHasKey('shipping_method_code', $snapshot);
    }

    private function pickupCart(): Cart
    {
        return (new CartService())->setShippingMethod($this->cartWith([$this->makeVariant('P-' . bin2hex(random_bytes(4)), 1500) => 1]), 'fake_pickup');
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
            'shipping_method_code' => 'fake_pickup',
            'payment_method_code'  => 'bank_transfer',
            'terms'                => '1',
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function csrf(array $data): array
    {
        return $data + [csrf_token() => csrf_hash()];
    }
}
