<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Payments;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Payments\Config\Payments as PaymentsConfig;
use IgniterShop\Payments\Libraries\PaymentReference;
use IgniterShop\Payments\Models\PaymentMethodModel;
use IgniterShop\Testing\Locales;
use RuntimeException;

/**
 * An active online payment method (`online`) on FakeGateway, for tests of
 * what the platform does with any online gateway: payments, notifications,
 * the return page, refunds. A gateway add-on tests its own driver against
 * its API instead. For classes extending IgniterShop\Testing\DatabaseTestCase.
 * Call forgetOnlineGateway() in tearDown().
 */
trait OnlineGatewayFixtures
{
    protected FakeGatewayApi $gateway;

    /**
     * The payment's id in the fake gateway.
     */
    protected string $transId = 'AB12-CD34-EF56';

    protected function enableOnlineGateway(): FakeGatewayApi
    {
        config(PaymentsConfig::class)->drivers[FakeGateway::CODE] = FakeGateway::class;

        $model = model(PaymentMethodModel::class, false);

        if ($model->where('code', 'online')->countAllResults() === 0) {
            $inserted = $model->insert([
                'code'                   => 'online',
                'driver'                 => FakeGateway::CODE,
                'fee_gross'              => 0,
                'config'                 => null,
                'allowed_shipping_codes' => null,
                'is_active'              => 1,
                'position'               => 3,
                'translations'           => [
                    Locales::default() => ['name' => 'Platba online', 'description' => ''],
                    Locales::second()  => ['name' => 'Online payment', 'description' => ''],
                ],
            ]);

            if ($inserted === false) {
                throw new RuntimeException(implode(' ', $model->errors()));
            }
        }

        $this->gateway    = new FakeGatewayApi();
        FakeGateway::$api = $this->gateway;

        return $this->gateway;
    }

    /**
     * The driver is neither configured nor registered any more; the
     * method's row stays (the test's transaction rolls it back).
     */
    protected function forgetOnlineGateway(): void
    {
        FakeGateway::$api = null;

        $config = config(PaymentsConfig::class);
        unset($config->drivers[FakeGateway::CODE]);
    }

    /**
     * The gateway's page the customer is sent to.
     */
    protected function gatewayUrl(?string $transId = null): string
    {
        return 'https://gateway.example/pay/' . ($transId ?? $this->transId);
    }

    /**
     * Queues the answer to "create payment".
     */
    protected function gatewayCreates(?string $transId = null): void
    {
        $transId ??= $this->transId;

        $this->gateway->respond(['transId' => $transId, 'redirect' => $this->gatewayUrl($transId)]);
    }

    /**
     * Queues the answer to "payment status" (PENDING, AUTHORIZED, PAID,
     * CANCELLED).
     *
     * @param array<string, mixed> $overrides
     */
    protected function gatewayReports(Order $order, string $status, array $overrides = []): void
    {
        $this->gateway->respond(array_merge([
            'price'   => (string) $order->total_gross,
            'curr'    => 'EUR',
            'refId'   => PaymentReference::for($order->number),
            'method'  => 'CARD',
            'transId' => $this->transId,
            'status'  => $status,
        ], $overrides));
    }

    /**
     * Queues the answer to "refund": accepted, or refused.
     */
    protected function gatewayRefunds(bool $accepted = true): void
    {
        $this->gateway->respond(['code' => $accepted ? 0 : 1]);
    }

    /**
     * The next refund times out: the gateway may have refunded or not.
     */
    protected function gatewayRefundTimesOut(): void
    {
        $this->gateway->timeOut();
    }

    /**
     * A notification body as the fake gateway sends it.
     *
     * @param array<string, mixed> $overrides
     */
    protected function notification(array $overrides = []): string
    {
        return json_encode(array_merge([
            'transId' => $this->transId,
            'secret'  => 'test-secret-value',
            'status'  => 'PAID',
        ], $overrides), JSON_THROW_ON_ERROR);
    }
}
