<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Account\Config\Account as AccountConfig;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Users\Services\StaffService;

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
        $result  = $this->hasStaffWithoutCustomer()
            ? ['orders' => [], 'total' => 0]
            : $this->account->orders($this->customer(), $this->user(), $page, $perPage);
        $pages = max(1, (int) ceil($result['total'] / $perPage));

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
        $user = $this->user();

        // Staff have no customer record, so no order of theirs to show
        if ($this->hasStaffWithoutCustomer()) {
            throw PageNotFoundException::forPageNotFound();
        }

        $order = $this->account->findOrder($this->customer(), $user, $publicId);

        if (! $order instanceof Order) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($order->belongsToUser((int) $user->id)) {
            return redirect()->route('order-show', [$order->public_id]);
        }

        return redirect()->to((new OrderLinks())->signedUrl($order));
    }

    /**
     * A staff account is never given a customer record (staff and customer
     * accounts are kept apart), so without one there is nothing to list.
     */
    private function hasStaffWithoutCustomer(): bool
    {
        $user = $this->user();

        return StaffService::isStaff($user) && ! model(CustomerModel::class, false)->findByUserId((int) $user->id) instanceof Customer;
    }
}
