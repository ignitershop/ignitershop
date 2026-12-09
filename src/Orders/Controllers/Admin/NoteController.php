<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Libraries\OrderTimeline;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OrderNotes;

/**
 * Internal notes on an order (orders.manage): add one, delete one's own.
 * htmx gets the refreshed timeline with a toast; without htmx the detail
 * page is reloaded with a flash message.
 */
class NoteController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money'];

    /**
     * POST admin/orders/{id}/notes (body)
     */
    public function create(string $id): RedirectResponse|string
    {
        $order = $this->order($id);
        $max   = config(OrdersConfig::class)->noteMaxLength;
        $post  = ['body' => (string) $this->request->getPost('body')];
        $rules = ['body' => ['label' => 'Orders.notes.body', 'rules' => 'required|string|max_length[' . $max . ']']];

        if (! $this->validateData($post, $rules)) {
            return $this->answer($order, 'danger', implode(' ', $this->validator?->getErrors() ?? []), $this->validator?->getErrors() ?? [], $post['body']);
        }

        try {
            (new OrderNotes())->add($order, $this->userId(), $post['body']);
        } catch (OrderException $e) {
            return $this->answer($order, 'danger', $e->getMessage(), $e->getErrors(), $post['body']);
        }

        return $this->answer($order, 'success', lang('Orders.notes.added'));
    }

    /**
     * POST admin/orders/{id}/notes/{noteId}/delete
     */
    public function delete(string $id, string $noteId): RedirectResponse|string
    {
        $order = $this->order($id);

        try {
            (new OrderNotes())->delete($order, (int) $noteId, $this->userId());
        } catch (OrderException $e) {
            return $this->answer($order, 'danger', $e->getMessage());
        }

        return $this->answer($order, 'success', lang('Orders.notes.deleted'));
    }

    /**
     * @param 'danger'|'success'    $type
     * @param array<string, string> $errors
     */
    private function answer(Order $order, string $type, string $message, array $errors = [], string $body = ''): RedirectResponse|string
    {
        if (! $this->wantsFragment()) {
            $redirect = redirect()->to(url_to('admin-order-show', $order->id));

            return $type === 'success' ? $redirect->with('message', $message) : $redirect->with('error', $message);
        }

        return view('IgniterShop\Orders\Views\Admin\_timeline', [
            'order'      => $order,
            'timeline'   => (new OrderTimeline())->build($order, $this->userId()),
            'noteErrors' => $errors,
            'noteBody'   => $body,
        ]) . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $type, 'message' => $message]);
    }

    private function order(string $id): Order
    {
        $order = model(OrderModel::class, false)->find((int) $id);

        if (! $order instanceof Order) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $order;
    }

    private function userId(): ?int
    {
        $id = auth()->id();

        return $id !== null ? (int) $id : null;
    }
}
