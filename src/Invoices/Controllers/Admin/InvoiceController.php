<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Contracts\InvoiceDetailCardInterface;
use IgniterShop\Invoices\Controllers\InvoiceFile;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Enums\InvoiceType;
use IgniterShop\Invoices\Exceptions\InvoiceException;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Invoices\Services\InvoiceDocuments;
use IgniterShop\Invoices\Services\InvoiceService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OrderStatus;

/**
 * Admin screens of invoices: the list, the detail, downloads, issuing an
 * invoice by hand and the credit note.
 */
class InvoiceController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money', 'format'];

    /**
     * GET admin/invoices?type=&q=&page=
     */
    public function index(): string
    {
        $type    = $this->request->getGet('type');
        $filters = [
            'type' => is_string($type) && InvoiceType::tryFrom($type) instanceof InvoiceType ? $type : '',
            'q'    => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
        ];
        $perPage = config(InvoicesConfig::class)->perPage;
        $page    = max(1, (int) $this->request->getGet('page'));
        $result  = model(InvoiceModel::class, false)->search($filters, $page, $perPage);

        return view('IgniterShop\Invoices\Views\Admin\index', [
            'invoices'  => $result['invoices'],
            'total'     => $result['total'],
            'page'      => $page,
            'pageCount' => max(1, (int) ceil($result['total'] / $perPage)),
            'filters'   => $filters,
            'orders'    => $this->orderNumbers($result['invoices']),
        ]);
    }

    /**
     * GET admin/invoices/{id}
     */
    public function show(string $id): string
    {
        $invoice = $this->invoice($id);
        $model   = model(InvoiceModel::class, false);

        return view('IgniterShop\Invoices\Views\Admin\show', [
            'invoice'    => $invoice,
            'data'       => $invoice->data,
            'order'      => model(OrderModel::class, false)->find($invoice->order_id),
            'references' => $invoice->references_invoice_id !== null ? $model->find($invoice->references_invoice_id) : null,
            'creditNote' => $invoice->isCreditNote() ? null : $model->creditNoteFor($invoice->id),
            'cards'      => $this->detailCards($invoice),
        ]);
    }

    /**
     * GET admin/invoices/{id}/pdf
     */
    public function pdf(string $id): ResponseInterface
    {
        $invoice = $this->invoice($id);

        return InvoiceFile::send($this->response, (new InvoiceDocuments())->pdf($invoice), $invoice->fileName(), 'application/pdf');
    }

    /**
     * GET admin/invoices/{id}/xml: the e-invoice, when the document has one.
     */
    public function xml(string $id): ResponseInterface
    {
        $invoice = $this->invoice($id);
        $path    = (new InvoiceDocuments())->xml($invoice);

        if ($path === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return InvoiceFile::send($this->response, $path, $invoice->fileName('xml'), 'application/xml');
    }

    /**
     * POST admin/invoices/order/{order id}: issues the order's invoice now.
     */
    public function issue(string $orderId): RedirectResponse
    {
        $order = model(OrderModel::class, false)->find((int) $orderId);

        if (! $order instanceof Order) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            $invoice = (new InvoiceService())->issueForOrder($order);
        } catch (InvoiceException $e) {
            return redirect()->to(url_to('admin-order-show', $order->id))->with('errors', [$e->getMessage()]);
        }

        return redirect()->to(url_to('admin-invoice-show', $invoice->id))->with('message', lang('Invoices.admin.issued', [$invoice->number]));
    }

    /**
     * POST admin/invoices/{id}/credit-note (reason): reverses the invoice.
     * A paid order is marked refunded as well, with the reason as the note.
     */
    public function creditNote(string $id): RedirectResponse
    {
        $invoice = $this->invoice($id);
        $post    = $this->request->getPost(['reason']);
        $rules   = ['reason' => ['label' => 'Invoices.fields.reason', 'rules' => 'permit_empty|string|max_length[500]']];

        if (! $this->validateData(is_array($post) ? $post : [], $rules)) {
            return $this->back($invoice)->with('errors', $this->validator?->getErrors() ?? []);
        }

        $reason = trim((string) ($post['reason'] ?? ''));
        $reason = $reason === '' ? null : $reason;

        try {
            $creditNote = (new InvoiceService())->creditNote($invoice, $reason);
            $order      = model(OrderModel::class, false)->find($invoice->order_id);

            if ($order instanceof Order && $order->paymentStatus() === PaymentStatus::Paid) {
                $userId = auth()->id();
                (new OrderStatus())->changePayment($order, PaymentStatus::Refunded, $userId !== null ? (int) $userId : null, $reason);
            }
        } catch (InvoiceException $e) {
            return $this->back($invoice)->with('errors', [$e->getMessage()]);
        } catch (OrderException $e) {
            return $this->back($invoice)->with('errors', $e->getErrors());
        }

        return redirect()->to(url_to('admin-invoice-show', $creditNote->id))->with('message', lang('Invoices.admin.creditNoteIssued', [$creditNote->number]));
    }

    /**
     * @param list<Invoice> $invoices
     *
     * @return array<int, string> order id => order number
     */
    private function orderNumbers(array $invoices): array
    {
        $ids = array_values(array_unique(array_map(static fn (Invoice $invoice): int => $invoice->order_id, $invoices)));

        if ($ids === []) {
            return [];
        }

        $numbers = [];

        foreach (model(OrderModel::class, false)->whereIn('id', $ids)->findAll() as $order) {
            $numbers[(int) $order->id] = (string) $order->number;
        }

        return $numbers;
    }

    private function invoice(string $id): Invoice
    {
        $invoice = model(InvoiceModel::class, false)->find((int) $id);

        if (! $invoice instanceof Invoice) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $invoice;
    }

    private function back(Invoice $invoice): RedirectResponse
    {
        return redirect()->to(url_to('admin-invoice-show', $invoice->id));
    }

    /**
     * The cards packages add to the detail (Invoices::$detailCards), as
     * HTML; a card with nothing to show is left out.
     *
     * @return list<string>
     */
    private function detailCards(Invoice $invoice): array
    {
        $cards = [];

        foreach (config(InvoicesConfig::class)->detailCards as $class) {
            $card = new $class();

            if (! $card instanceof InvoiceDetailCardInterface) {
                continue;
            }

            $html = $card->render($invoice);

            if ($html !== '') {
                $cards[] = $html;
            }
        }

        return $cards;
    }
}
