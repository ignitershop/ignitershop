<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;

/**
 * The customer's download link of a document. It lives under the order
 * page (orders/{public id}/invoices/{number}) and follows the same rule:
 * a signed URL, with the same lifetime as the order link, or the
 * signed-in owner of the order.
 *
 * @internal
 */
final class InvoiceLinks
{
    public function signedUrl(Order $order, Invoice $invoice): string
    {
        return OrderLinks::sign('order-invoice', $order->public_id, $invoice->number);
    }

    /**
     * OrderLinks::VALID, EXPIRED (a genuine link past its expiry) or INVALID.
     */
    public function access(Order $order, Invoice $invoice, IncomingRequest $request, ?int $userId): string
    {
        return $invoice->order_id === $order->id ? (new OrderLinks())->access($order, $request, $userId) : OrderLinks::INVALID;
    }
}
