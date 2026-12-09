<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Services\OnlinePayments;
use IgniterShop\Payments\Exceptions\GatewayException;

/**
 * Sends the customer to the gateway after checkout or from the order
 * page's "Pay" button.
 *
 * A boosted (htmx) form cannot follow a redirect to another origin, so it
 * gets `HX-Redirect` and the browser navigates itself; a plain form gets
 * a 303. The CSP's form-action lists the gateway origin for the latter.
 *
 * The browser that started a payment is remembered in the session for
 * Orders::$paymentReturnLifetime seconds, so coming back from the gateway
 * it lands on its order page without a signed link in the return URL.
 *
 * @internal
 */
final readonly class PaymentRedirect
{
    public const string SESSION_KEY = 'online_payments';

    private OrdersConfig $config;

    public function __construct(?OrdersConfig $config = null, private ?OnlinePayments $payments = null)
    {
        $this->config = $config ?? config(OrdersConfig::class);
    }

    /**
     * Signed URL of the order's "Pay" form.
     */
    public static function payUrl(Order $order): string
    {
        return OrderLinks::sign('order-pay', $order->public_id);
    }

    /**
     * Starts the payment and answers with the redirect to the gateway, or
     * back to the order page with a message when that is not possible.
     */
    public function toGateway(Order $order, IncomingRequest $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $url = ($this->payments ?? new OnlinePayments())->begin($order, url_to('order-payment-return', $order->public_id));
        } catch (OrderException $e) {
            return $this->toOrder($order, 'error', implode(' ', $e->getErrors()));
        } catch (GatewayException $e) {
            log_message('error', 'Order {number}: the online payment could not be started: {message}', ['number' => $order->number, 'message' => $e->getMessage()]);

            return $this->toOrder($order, 'error', lang('Orders.online.gatewayError'));
        }

        if ($url === null) {
            return $this->toOrder($order, 'paymentResult', 'paid');
        }

        $this->grant($order);

        if ($request->getHeaderLine('HX-Request') === 'true') {
            // text/html, so BoostBoundary lets the header through.
            return $response->setStatusCode(200)->setContentType('text/html')->setHeader('HX-Redirect', $url)->setBody('');
        }

        return redirect()->to($url, 303);
    }

    /**
     * Whether this browser started a payment of the order recently.
     */
    public function granted(Order $order): bool
    {
        $grants = session()->get(self::SESSION_KEY);

        return is_array($grants) && is_int($grants[$order->public_id] ?? null) && $grants[$order->public_id] >= time();
    }

    private function grant(Order $order): void
    {
        $grants = session()->get(self::SESSION_KEY);
        $grants = is_array($grants) ? array_filter($grants, static fn ($until): bool => is_int($until) && $until >= time()) : [];

        $grants[$order->public_id] = time() + $this->config->paymentReturnLifetime;
        session()->set(self::SESSION_KEY, $grants);
    }

    private function toOrder(Order $order, string $flash, string $value): ResponseInterface
    {
        return redirect()->to((new OrderLinks())->signedUrl($order))->with($flash, $value);
    }
}
