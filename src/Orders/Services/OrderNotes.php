<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\Events\Events;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderNote;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderNoteModel;

/**
 * Internal notes on an order, written by staff in the admin and never
 * shown to the customer. Staff may delete their own notes only.
 *
 * Both actions are audited (the note id, never its text, which may hold
 * personal data) and fire `order.noteAdded` (Order, OrderNote) or
 * `order.noteDeleted` (Order, OrderNote).
 *
 * @internal
 */
final readonly class OrderNotes
{
    private OrderNoteModel $notes;
    private int $maxLength;

    public function __construct(?OrderNoteModel $notes = null, ?OrdersConfig $config = null)
    {
        $this->notes     = $notes ?? model(OrderNoteModel::class, false);
        $this->maxLength = ($config ?? config(OrdersConfig::class))->noteMaxLength;
    }

    /**
     * @throws OrderException when the note is empty or too long
     */
    public function add(Order $order, ?int $userId, string $body): OrderNote
    {
        $body = trim(str_replace("\r\n", "\n", $body));

        if ($body === '') {
            throw OrderException::withErrors(['body' => lang('Orders.notes.empty')]);
        }

        if (mb_strlen($body) > $this->maxLength) {
            throw OrderException::withErrors(['body' => lang('Orders.notes.tooLong', [$this->maxLength])]);
        }

        $id = $this->notes->insert([
            'order_id' => $order->id,
            'user_id'  => $userId,
            'type'     => OrderNote::TYPE_NOTE,
            'body'     => $body,
        ]);

        $note = $this->notes->find($id);
        assert($note instanceof OrderNote);

        (new AuditLogger())->log('order.note', 'order', $order->id, ['note' => ['from' => null, 'to' => $note->id]], $userId);
        Events::trigger('order.noteAdded', $order, $note);

        return $note;
    }

    /**
     * @throws OrderException when the note is not the user's own note on this order
     */
    public function delete(Order $order, int $noteId, ?int $userId): void
    {
        $note = $this->notes->find($noteId);

        if (! $note instanceof OrderNote || $note->order_id !== $order->id || ! $note->isDeletableBy($userId)) {
            throw OrderException::withErrors(['note' => lang('Orders.notes.notYours')]);
        }

        $this->notes->delete($note->id);

        (new AuditLogger())->log('order.noteDeleted', 'order', $order->id, ['note' => ['from' => $note->id, 'to' => null]], $userId);
        Events::trigger('order.noteDeleted', $order, $note);
    }
}
