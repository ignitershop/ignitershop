<?php

declare(strict_types=1);

namespace Tests\Support\Shipping;

use CodeIgniter\Config\Factories;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Services\OrderPlacementService;
use IgniterShop\Shipping\Config\Shipping as ShippingConfig;
use IgniterShop\Shipping\Data\PickupPoint;
use IgniterShop\Shipping\Models\ShippingMethodModel;
use IgniterShop\Testing\Locales;
use RuntimeException;

/**
 * The fake carrier registered next to the real ones, with two active
 * methods: `fake_pickup` (pickup points) and `fake_home` (address). For
 * classes extending IgniterShop\Testing\DatabaseTestCase that also use
 * CartFixtures and OrderFixtures.
 */
trait FakeCarrierFixtures
{
    protected function setUpFakeCarrier(): void
    {
        FakeCarrier::reset();

        $config = new ShippingConfig();
        $config->carriers += [FakeCarrier::CODE => FakeCarrier::class];
        $config->drivers += [FakePickupDriver::CODE => FakePickupDriver::class, FakeHomeDriver::CODE => FakeHomeDriver::class];
        Factories::injectMock('config', ShippingConfig::class, $config);

        $model = model(ShippingMethodModel::class, false);

        foreach ([FakePickupDriver::CODE, FakeHomeDriver::CODE] as $code) {
            $inserted = $model->insert([
                'code'         => $code,
                'driver'       => $code,
                'price_gross'  => 300,
                'config'       => json_encode(['tracking_url' => 'https://track.example.com/{number}'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                'is_active'    => 1,
                'position'     => 9,
                'translations' => [
                    Locales::default() => ['name' => 'Fake ' . $code, 'description' => ''],
                    Locales::second()  => ['name' => 'Fake ' . $code, 'description' => ''],
                ],
            ]);

            if ($inserted === false) {
                throw new RuntimeException(implode(' ', $model->errors()));
            }
        }
    }

    protected function tearDownFakeCarrier(): void
    {
        FakeCarrier::reset();
    }

    protected function fakePoint(string $code = 'A1'): PickupPoint
    {
        return new PickupPoint(FakeCarrier::CODE, $code, 'Fake point ' . $code, 'Fake 1', 'Springfield', '12345', 'SK', PickupPoint::TYPE_BOX, ['locker' => 'L' . $code]);
    }

    /**
     * @param array<int, int> $lines variant id => quantity
     */
    protected function fakeOrder(array $lines, string $method = 'fake_pickup', string $payment = 'bank_transfer'): Order
    {
        $service = new CartService();
        $cart    = $service->setShippingMethod($this->cartWith($lines), $method);

        if ($method === 'fake_pickup') {
            $cart = $service->setPickupPoint($cart, $this->fakePoint());
        }

        return (new OrderPlacementService())->place($cart, $this->checkoutData([
            'shippingMethodCode' => $method,
            'paymentMethodCode'  => $payment,
        ]));
    }
}
