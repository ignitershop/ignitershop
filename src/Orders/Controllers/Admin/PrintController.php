<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderSelection;
use IgniterShop\Orders\Libraries\PickList;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Settings\Services\SellerSettings;

/**
 * Print pages of orders (orders.manage), without the admin around them:
 * packing slips, one page per order, and the pick list of several orders.
 * Opened in a new tab (hx-boost="false", target="_blank") from the order
 * detail and the bulk bar of the list.
 */
class PrintController extends BaseController
{
    /**
     * GET admin/orders/print/packing-slips?order_ids[]=
     */
    public function packingSlips(): RedirectResponse|string
    {
        $orders = $this->orders();

        if (! is_array($orders)) {
            return $orders;
        }

        return view('IgniterShop\Orders\Views\Admin\print\packing_slips', [
            'orders' => $orders,
            'items'  => model(OrderItemModel::class, false)->forOrders(array_map(static fn (Order $order): int => $order->id, $orders)),
            'seller' => (new SellerSettings())->all(),
        ]);
    }

    /**
     * GET admin/orders/print/pick-list?order_ids[]=
     */
    public function pickList(): RedirectResponse|string
    {
        $orders = $this->orders();

        if (! is_array($orders)) {
            return $orders;
        }

        $rows = PickList::build($orders, model(OrderItemModel::class, false)->forOrders(array_map(static fn (Order $order): int => $order->id, $orders)));

        return view('IgniterShop\Orders\Views\Admin\print\pick_list', [
            'orders' => $orders,
            'rows'   => $rows,
            'pieces' => PickList::total($rows),
        ]);
    }

    /**
     * The checked orders by number, or the list with the reason when there
     * are none or too many.
     *
     * @return list<Order>|RedirectResponse
     */
    private function orders(): array|RedirectResponse
    {
        $limit = config(OrdersConfig::class)->bulkLimit;
        $ids   = OrderSelection::ids($this->request->getGet('order_ids'));

        if (count($ids) > $limit) {
            return redirect()->to(url_to('admin-orders'))->with('error', lang('Orders.bulk.tooMany', [$limit]));
        }

        /** @var list<Order> $orders */
        $orders = $ids === [] ? [] : model(OrderModel::class, false)->whereIn('id', $ids)->orderBy('number', 'ASC')->findAll();

        if ($orders === []) {
            return redirect()->to(url_to('admin-orders'))->with('error', lang('Orders.bulk.invalid'));
        }

        return $orders;
    }
}
