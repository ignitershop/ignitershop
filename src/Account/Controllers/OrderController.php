<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Account\Config\Account as AccountConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;

/**
 * account/orders: the customer's order history. The detail is the Orders
 * domain's order page; this controller only checks ownership and sends
 * the customer there.
 */
class OrderController extends AccountBaseController
{
    public function index(): string
    {
        $perPage = config(AccountConfig::class)->ordersPerPage;
        $page    = max(1, (int) $this->request->getGet('page'));
        $result  = $this->account->orders($this->customer(), $this->user(), $page, $perPage);
        $pages   = max(1, (int) ceil($result['total'] / $perPage));

        return view('IgniterShop\Account\Views\Shop\orders', [
            'active' => 'orders',
            'orders' => $result['orders'],
            'page'   => min($page, $pages),
            'pages'  => $pages,
        ]);
    }

    /**
     * GET account/orders/{public id}. An order placed while signed in opens
     * on the plain order page (the owner may see it); one placed as a guest
     * before the account existed belongs to the customer only, so it gets
     * the signed link, the same one its confirmation e-mail carries.
     */
    public function show(string $publicId): RedirectResponse
    {
        $user  = $this->user();
        $order = $this->account->findOrder($this->customer(), $user, $publicId);

        if (! $order instanceof Order) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($order->belongsToUser((int) $user->id)) {
            return redirect()->route('order-show', [$order->public_id]);
        }

        return redirect()->to((new OrderLinks())->signedUrl($order));
    }
}
