<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Cells;

use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Orders\Services\CustomerOrders;

/**
 * The invoices and credit notes card of the admin customer detail (slot
 * `customers.admin.show`, a page that customers.manage guards). The
 * numbers link to the invoice for staff who may manage orders.
 *
 * @internal
 */
final class CustomerInvoices
{
    public function admin(int $customerId, ?int $userId): string
    {
        $orderNumbers = (new CustomerOrders())->numbers($customerId, $userId);

        /** @var list<Invoice> $invoices */
        $invoices = $orderNumbers === [] ? [] : model(InvoiceModel::class, false)
            ->whereIn('order_id', array_keys($orderNumbers))
            ->orderBy('issued_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();

        return view('IgniterShop\Invoices\Views\Admin\_customer', [
            'invoices'     => $invoices,
            'orderNumbers' => $orderNumbers,
            'canSeeOrders' => auth()->user()?->can('orders.manage') === true,
        ], ['saveData' => false]);
    }
}
