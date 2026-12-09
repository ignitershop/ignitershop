<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Cells;

use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Libraries\InvoiceLinks;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Orders\Entities\Order;

/**
 * The documents of an order, shown inside the Orders views (slots
 * `orders.shop.show` and `orders.admin.show`): download links on the
 * customer's order page, and the invoice section of the admin order
 * detail. The Orders views only render these where the viewer may already
 * see the order.
 *
 * @internal
 */
final class OrderInvoices
{
    /**
     * For the customer's order page: signed download links.
     */
    public function shop(Order $order): string
    {
        $invoices = model(InvoiceModel::class, false)->allForOrder($order->id);

        if ($invoices === []) {
            return '';
        }

        $links = new InvoiceLinks();

        return view('IgniterShop\Invoices\Views\Shop\_order', [
            'documents' => array_map(static fn (Invoice $invoice): array => [
                'label' => $invoice->type()->label() . ' ' . $invoice->number,
                'url'   => $links->signedUrl($order, $invoice),
            ], $invoices),
        ], ['saveData' => false]);
    }

    /**
     * For the admin order detail: the documents and "issue now".
     */
    public function admin(Order $order): string
    {
        $invoices   = model(InvoiceModel::class, false)->allForOrder($order->id);
        $hasInvoice = array_filter($invoices, static fn (Invoice $invoice): bool => ! $invoice->isCreditNote()) !== [];

        return view('IgniterShop\Invoices\Views\Admin\_order', [
            'order'    => $order,
            'invoices' => $invoices,
            'canIssue' => ! $hasInvoice && ! $order->isCancelled(),
        ], ['saveData' => false]);
    }
}
