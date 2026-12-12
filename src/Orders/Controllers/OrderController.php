<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\ExpiredLinkPage;
use IgniterShop\Orders\Libraries\OrderItemImages;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Libraries\OrderNextSteps;
use IgniterShop\Orders\Libraries\OrderProgress;
use IgniterShop\Orders\Libraries\PaymentInstructions;
use IgniterShop\Orders\Libraries\PaymentRedirect;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\PaymentModel;
use IgniterShop\Orders\Services\OnlinePayments;
use IgniterShop\Orders\Services\OrderLinkRequests;

/**
 * The customer's order page, also the thank-you page after checkout.
 */
class OrderController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money', 'format'];

    /**
     * GET orders/{public id}. A genuine expired link gets the expired-link
     * page (410); anyone else a 404, the same as for an order that does
     * not exist.
     */
    public function show(string $publicId): ResponseInterface|string
    {
        $order  = model(OrderModel::class, false)->findByPublicId($publicId);
        $userId = auth()->id();
        $access = $order instanceof Order && $this->request instanceof IncomingRequest
            ? (new OrderLinks())->access($order, $this->request, $userId !== null ? (int) $userId : null)
            : OrderLinks::INVALID;

        if ($access === OrderLinks::EXPIRED && $order instanceof Order) {
            return ExpiredLinkPage::respond($order, $this->response);
        }

        if (! $order instanceof Order || $access !== OrderLinks::VALID) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');

        $locale = $this->request->getLocale();
        $result = session()->getFlashdata('paymentResult');
        $canPay = (new OnlinePayments())->canPay($order);

        $items = model(OrderItemModel::class, false)->forOrder($order->id);

        return view('IgniterShop\Orders\Views\Shop\show', [
            'active'       => 'orders',
            'owner'        => $order->belongsToUser($userId !== null ? (int) $userId : null),
            'order'        => $order,
            'items'        => $items,
            'itemImages'   => (new OrderItemImages())->forPage($items, 64),
            'instructions' => $order->awaitsPayment()
                ? PaymentInstructions::present(model(PaymentModel::class, false)->firstPayment($order->id), $locale, $order->currency)
                : null,
            'steps'         => (new OrderProgress())->forPage($order, $locale),
            'nextSteps'     => (new OrderNextSteps())->forOrder($order, null, $items),
            'justPlaced'    => session()->getFlashdata('orderPlaced') === $order->public_id,
            'paymentResult' => in_array($result, ['paid', 'pending', 'cancelled'], true) ? $result : null,
            'payUrl'        => $canPay ? PaymentRedirect::payUrl($order) : null,
        ]);
    }

    /**
     * POST orders/{public id}/link (email), from the expired-link page: a
     * fresh link goes to the order's own address when the typed one
     * matches it (OrderLinkRequests). The answer is the same whether the
     * order exists and the address matched or not.
     */
    public function requestLink(string $publicId): string
    {
        ExpiredLinkPage::noIndex($this->response);

        $requests = new OrderLinkRequests();

        if (! $requests->clientAllowed($this->request->getIPAddress())) {
            return ExpiredLinkPage::render($publicId, ['notice' => lang('Orders.link.tooMany')]);
        }

        $email = $this->request->getPost('email');
        $data  = ['email' => is_string($email) ? trim($email) : ''];

        if (! $this->validateData($data, ['email' => ['label' => 'Orders.link.email', 'rules' => 'required|valid_email|max_length[255]']])) {
            return ExpiredLinkPage::render($publicId, ['error' => $this->validator?->getError('email'), 'email' => $data['email']]);
        }

        $order = model(OrderModel::class, false)->findByPublicId($publicId);

        if ($order instanceof Order) {
            $requests->request($order, $data['email']);
        }

        return ExpiredLinkPage::render($publicId, ['sent' => true]);
    }
}
