<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\ExpiredLinkPage;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Returns\Libraries\OrderAccess;
use IgniterShop\Returns\Libraries\ReturnsMailer;

/**
 * The shared part of the withdrawal and complaint pages: e-mailing the
 * signed entry link to an order found by its number and e-mail, entering
 * from that link or the one on the order page, and
 * checking access (OrderAccess) before a form is shown or submitted.
 */
abstract class ReturnsController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money', 'form'];

    /**
     * GET withdrawal | complaint: order number and e-mail.
     */
    public function lookup(): string
    {
        $this->noIndex();

        return view('IgniterShop\Returns\Views\Shop\lookup', [
            'kind' => $this->kind(),
        ]);
    }

    /**
     * POST withdrawal | complaint (number, email): when they match an
     * order, its e-mail gets the signed entry link (ReturnsMailer
     * `access`). Knowing the number and e-mail alone opens nothing.
     */
    public function find(): RedirectResponse
    {
        $rules = [
            'number' => ['label' => 'Returns.fields.orderNumber', 'rules' => 'required|regex_match[/\A\s*\d{10}\s*\z/]'],
            'email'  => ['label' => 'Returns.fields.email', 'rules' => 'required|valid_email|max_length[255]'],
        ];
        $post = $this->request->getPost(['number', 'email']);

        if (! $this->validateData(is_array($post) ? $post : [], $rules)) {
            return redirect()->route($this->kind())->withInput()->with('errors', $this->validator?->getErrors() ?? []);
        }

        $access = new OrderAccess();
        $order  = $access->lookup((string) $post['number'], (string) $post['email']);

        // The signed-in owner (or a visitor who already proved access)
        // goes straight on; that tells them nothing they do not know.
        if ($order instanceof Order && $access->allows($order)) {
            return redirect()->route($this->kind() . '-form', [$order->public_id]);
        }

        // Anyone else proves they read the order's mailbox: the signed
        // entry link goes there. The answer is the same whether the order
        // exists or not, so numbers cannot be probed.
        if ($order instanceof Order) {
            (new ReturnsMailer())->queue($this->kind(), $order->id, ReturnsMailer::ACCESS);
        }

        return redirect()->route($this->kind())->with('message', lang('Returns.linkSent'));
    }

    /**
     * GET orders/{public id}/withdrawal | complaint: the signed link from
     * the order page. A genuine expired link gets the expired-link page;
     * anyone else a 404.
     */
    public function enter(string $publicId): ResponseInterface
    {
        $order  = model(OrderModel::class, false)->findByPublicId($publicId);
        $access = new OrderAccess();
        $entry  = $order instanceof Order && $this->request instanceof IncomingRequest ? $access->entry($order, $this->request) : OrderLinks::INVALID;

        if ($entry === OrderLinks::EXPIRED && $order instanceof Order) {
            return ExpiredLinkPage::respond($order, $this->response);
        }

        if (! $order instanceof Order || $entry !== OrderLinks::VALID) {
            throw PageNotFoundException::forPageNotFound();
        }

        $access->grant($order);

        return redirect()->route($this->kind() . '-form', [$order->public_id]);
    }

    /**
     * `withdrawal` or `complaint`: the route and language key prefix.
     */
    abstract protected function kind(): string;

    /**
     * The order, when this visitor may use its forms; a 404 otherwise.
     */
    protected function accessibleOrder(string $publicId): Order
    {
        $order = model(OrderModel::class, false)->findByPublicId($publicId);

        if (! $order instanceof Order || ! (new OrderAccess())->allows($order)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $order;
    }

    protected function orderById(int $orderId): Order
    {
        $order = model(OrderModel::class, false)->find($orderId);

        if (! $order instanceof Order || ! (new OrderAccess())->allows($order)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $order;
    }

    /**
     * What the pages of an order need to sit in the right layout: the
     * signed-in owner gets the account (navigation item "orders"), anyone
     * else the shop layout; `orderUrl` is the way back to the order page.
     *
     * @return array{active: string, owner: bool, orderUrl: string}
     */
    protected function frame(Order $order): array
    {
        $userId = auth()->id();
        $owner  = $order->belongsToUser($userId !== null ? (int) $userId : null);

        return [
            'active'   => 'orders',
            'owner'    => $owner,
            'orderUrl' => $owner ? url_to('account-order', $order->public_id) : (new OrderLinks())->signedUrl($order),
        ];
    }

    protected function noIndex(): void
    {
        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');
    }

    protected function locale(): string
    {
        return $this->request instanceof IncomingRequest ? $this->request->getLocale() : config('App')->defaultLocale;
    }
}
