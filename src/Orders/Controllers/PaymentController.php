<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Core\Libraries\ClientAddress;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\PaymentTransaction;
use IgniterShop\Orders\Libraries\ExpiredLinkPage;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Libraries\PaymentRedirect;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\PaymentTransactionModel;
use IgniterShop\Orders\Services\OnlinePayments;
use IgniterShop\Payments\Data\GatewayNotification;
use IgniterShop\Payments\Exceptions\GatewayException;
use IgniterShop\Payments\Exceptions\NotificationRejectedException;

/**
 * Online payments of an order: start or retry, the customer's return
 * from the gateway, and the gateway's notifications.
 */
class PaymentController extends BaseController
{
    /**
     * POST orders/{public id}/pay, from the order page's signed form (or
     * the signed-in owner). Rate limited per IP. An expired form gets the
     * expired-link page.
     */
    public function pay(string $publicId): ResponseInterface
    {
        $order  = model(OrderModel::class, false)->findByPublicId($publicId);
        $userId = auth()->id();
        $access = $order instanceof Order && $this->request instanceof IncomingRequest
            ? (new OrderLinks())->access($order, $this->request, $userId !== null ? (int) $userId : null)
            : OrderLinks::INVALID;

        if ($access === OrderLinks::EXPIRED && $order instanceof Order) {
            return ExpiredLinkPage::respond($order, $this->response);
        }

        if (! $order instanceof Order || ! $this->request instanceof IncomingRequest || $access !== OrderLinks::VALID) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $this->allowed('order-pay')) {
            return redirect()->to((new OrderLinks())->signedUrl($order))->with('error', lang('Orders.online.tooManyAttempts'));
        }

        return (new PaymentRedirect())->toGateway($order, $this->request, $this->response);
    }

    /**
     * GET payments/return/{public id}: the gateway sends the customer
     * back here. Query parameters are never read; the state is fetched
     * from the gateway. The browser that started the payment (or the
     * signed-in owner) goes on to its order page; anyone else only gets a
     * neutral page, because the public id alone opens nothing.
     */
    public function returned(string $publicId): ResponseInterface|string
    {
        $order = model(OrderModel::class, false)->findByPublicId($publicId);

        if (! $order instanceof Order) {
            throw PageNotFoundException::forPageNotFound();
        }

        $transaction = null;

        if ($this->allowed('payment-return')) {
            try {
                $transaction = (new OnlinePayments())->syncLatest($order);
            } catch (GatewayException $e) {
                log_message('error', 'Order {number}: payment status not available on return: {message}', ['number' => $order->number, 'message' => $e->getMessage()]);
            }
        }

        $transaction ??= model(PaymentTransactionModel::class, false)->latestPayment($order->id);
        $order = model(OrderModel::class, false)->find($order->id);
        assert($order instanceof Order);

        $result = match (true) {
            $order->isPaid()                                                                                            => 'paid',
            $transaction instanceof PaymentTransaction && $transaction->status === PaymentTransaction::STATUS_CANCELLED => 'cancelled',
            default                                                                                                     => 'pending',
        };

        $userId = auth()->id();

        if ($order->belongsToUser($userId !== null ? (int) $userId : null) || (new PaymentRedirect())->granted($order)) {
            // Straight from checkout: the order page still thanks for it.
            session()->keepFlashdata('orderPlaced');

            return redirect()->to((new OrderLinks())->signedUrl($order))->with('paymentResult', $result);
        }

        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');

        return view('IgniterShop\Orders\Views\Shop\payment_return');
    }

    /**
     * POST payments/notify/{payment method code}: the gateway's
     * notification. No CSRF token (an `except` entry in the app
     * Registrar); the driver verifies the sender instead, and the state is
     * fetched from the gateway. In this order:
     *
     *  1. 429 above Orders::$notificationsPerMinute requests per minute and IP
     *  2. 413 for a body above Orders::$notificationMaxBytes
     *  3. 403 unless the driver accepts the sender (address, credentials)
     *  4. 503 when the status cannot be fetched, so the gateway retries
     *  5. 200 once applied, also for a transaction that is not ours
     */
    public function notify(string $code): ResponseInterface
    {
        $config = config(OrdersConfig::class);
        $ip     = $this->request->getIPAddress();

        if (service('throttler')->check('payment-notify-' . ClientAddress::key($ip), $config->notificationsPerMinute, MINUTE) === false) {
            return $this->reply(ResponseInterface::HTTP_TOO_MANY_REQUESTS)->setHeader('Retry-After', '60');
        }

        $body = (string) $this->request->getBody();

        if (strlen($body) > $config->notificationMaxBytes) {
            return $this->reply(ResponseInterface::HTTP_PAYLOAD_TOO_LARGE);
        }

        try {
            (new OnlinePayments())->handleNotification($code, new GatewayNotification($ip, $body, $this->request->getHeaderLine('Content-Type')));
        } catch (NotificationRejectedException $e) {
            log_message('warning', 'Payment notification ({code}) from {ip} rejected: {message}', ['code' => $code, 'ip' => $ip, 'message' => $e->getMessage()]);

            return $this->reply(ResponseInterface::HTTP_FORBIDDEN);
        } catch (GatewayException $e) {
            log_message('error', 'Payment notification ({code}): status not available: {message}', ['code' => $code, 'message' => $e->getMessage()]);

            return $this->reply(ResponseInterface::HTTP_SERVICE_UNAVAILABLE);
        }

        return $this->reply(ResponseInterface::HTTP_OK);
    }

    private function allowed(string $bucket): bool
    {
        $limit = config(OrdersConfig::class)->paymentAttemptsPerMinute;

        return service('throttler')->check($bucket . '-' . ClientAddress::key($this->request->getIPAddress()), $limit, MINUTE) !== false;
    }

    private function reply(int $status): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setContentType('text/plain')->setBody($status === 200 ? 'OK' : '');
    }
}
