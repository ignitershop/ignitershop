<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Libraries\InvoiceLinks;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Invoices\Services\InvoiceDocuments;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\ExpiredLinkPage;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Models\OrderModel;

/**
 * The customer's download of an invoice or credit note PDF.
 */
class InvoiceController extends BaseController
{
    /**
     * GET orders/{public id}/invoices/{number}: a signed URL or the
     * signed-in owner, like the order page. A genuine expired link gets
     * the expired-link page; anyone else a 404.
     */
    public function download(string $publicId, string $number): ResponseInterface
    {
        $order   = model(OrderModel::class, false)->findByPublicId($publicId);
        $invoice = $order instanceof Order ? model(InvoiceModel::class, false)->findByNumber($order->id, $number) : null;
        $userId  = auth()->id();

        $access = $order instanceof Order && $invoice instanceof Invoice && $this->request instanceof IncomingRequest
            ? (new InvoiceLinks())->access($order, $invoice, $this->request, $userId !== null ? (int) $userId : null)
            : OrderLinks::INVALID;

        if ($access === OrderLinks::EXPIRED && $order instanceof Order) {
            return ExpiredLinkPage::respond($order, $this->response);
        }

        if (! $order instanceof Order || ! $invoice instanceof Invoice || $access !== OrderLinks::VALID) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');

        return InvoiceFile::send($this->response, (new InvoiceDocuments())->pdf($invoice), $invoice->fileName(), 'application/pdf');
    }
}
