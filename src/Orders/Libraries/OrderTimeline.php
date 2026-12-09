<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Models\UserModel;
use IgniterShop\Orders\Data\TimelineEntry;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderHistoryEntry;
use IgniterShop\Orders\Entities\OrderNote;
use IgniterShop\Orders\Entities\OrderShipment;
use IgniterShop\Orders\Entities\PaymentTransaction;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderHistoryModel;
use IgniterShop\Orders\Models\OrderNoteModel;
use IgniterShop\Orders\Models\PaymentTransactionModel;
use IgniterShop\Orders\Models\ShipmentModel;
use IgniterShop\Shipping\Enums\ShipmentStatus;

/**
 * The admin timeline of an order: status and payment history, online
 * payments and refunds, the shipment, internal notes and edits of the
 * contact details, merged and newest first. For staff only; nothing of it
 * reaches the customer's order page.
 *
 * @internal
 */
final class OrderTimeline
{
    /**
     * @param int|null $viewerId the staff member looking at it: may delete their own notes
     *
     * @return list<TimelineEntry>
     */
    public function build(Order $order, ?int $viewerId): array
    {
        helper('money');

        $history  = model(OrderHistoryModel::class, false)->forOrder($order->id);
        $txs      = model(PaymentTransactionModel::class, false)->forOrder($order->id);
        $notes    = model(OrderNoteModel::class, false)->forOrder($order->id);
        $shipment = model(ShipmentModel::class, false)->forOrder($order->id);
        $staff    = $this->staff([
            ...array_map(static fn (OrderHistoryEntry $entry): ?int => $entry->user_id, $history),
            ...array_map(static fn (PaymentTransaction $tx): ?int => $tx->user_id, $txs),
            ...array_map(static fn (OrderNote $note): ?int => $note->user_id, $notes),
            $shipment?->created_by,
        ]);
        $author = static fn (?int $userId): string => $userId === null ? lang('Orders.admin.system') : ($staff[$userId] ?? '#' . $userId);
        $events = [];

        foreach ($history as $entry) {
            $events[] = $this->historyEntry($entry, $order, $author($entry->user_id));
        }

        foreach ($txs as $tx) {
            $events[] = new TimelineEntry(
                TimelineEntry::TYPE_TRANSACTION,
                $tx->created_at ?? $order->placed_at,
                lang($tx->isRefund() ? 'Orders.timeline.refund' : 'Orders.timeline.transaction', [format_money($tx->amount), $tx->statusLabel()]),
                $tx->note,
                $author($tx->user_id),
            );
        }

        if ($shipment instanceof OrderShipment) {
            array_push($events, ...$this->shipmentEntries($shipment, $order, $author($shipment->created_by), $author(null)));
        }

        foreach ($notes as $note) {
            $events[] = $this->noteEntry($note, $order, $author($note->user_id), $viewerId);
        }

        return $this->newestFirst($events);
    }

    private function historyEntry(OrderHistoryEntry $entry, Order $order, string $author): TimelineEntry
    {
        $at = $entry->created_at ?? $order->placed_at;

        if ($entry->field === OrderHistoryEntry::FIELD_PAYMENT_STATUS) {
            return new TimelineEntry(TimelineEntry::TYPE_PAYMENT, $at, lang('Orders.timeline.payment', [
                self::paymentLabel($entry->from_status),
                self::paymentLabel($entry->to_status),
            ]), $entry->note, $author);
        }

        $title = $entry->from_status === null
            ? lang('Orders.timeline.placed')
            : lang('Orders.timeline.status', [self::statusLabel($entry->from_status), self::statusLabel($entry->to_status)]);

        return new TimelineEntry(TimelineEntry::TYPE_STATUS, $at, $title, $entry->note, $author);
    }

    /**
     * @return list<TimelineEntry>
     */
    private function shipmentEntries(OrderShipment $shipment, Order $order, string $creator, string $system): array
    {
        $created = $shipment->created_at ?? $order->placed_at;
        $entries = [new TimelineEntry(
            TimelineEntry::TYPE_SHIPMENT,
            $created,
            lang('Orders.timeline.shipmentCreated', [$shipment->displayNumber()]),
            null,
            $creator,
        )];

        if ($shipment->status_at instanceof Time && $shipment->status() !== ShipmentStatus::Created) {
            $entries[] = new TimelineEntry(
                TimelineEntry::TYPE_SHIPMENT,
                $shipment->status_at,
                lang('Orders.timeline.shipmentStatus', [$shipment->statusText()]),
                null,
                $system,
            );
        }

        return $entries;
    }

    private function noteEntry(OrderNote $note, Order $order, string $author, ?int $viewerId): TimelineEntry
    {
        $at = $note->created_at ?? $order->placed_at;

        if ($note->isNote()) {
            return new TimelineEntry(TimelineEntry::TYPE_NOTE, $at, lang('Orders.timeline.note'), $note->body, $author, $note->id, $note->isDeletableBy($viewerId));
        }

        $parts = array_map(static fn (string $part): string => lang('Orders.fields.' . $part), $note->changedFields());

        return new TimelineEntry(TimelineEntry::TYPE_CONTACT, $at, lang('Orders.timeline.contact', [implode(', ', $parts)]), null, $author);
    }

    /**
     * Newest first; events of the same second keep their order reversed,
     * so the later one stays on top.
     *
     * @param list<TimelineEntry> $events
     *
     * @return list<TimelineEntry>
     */
    private function newestFirst(array $events): array
    {
        $keys = array_keys($events);

        usort($keys, static fn (int $a, int $b): int => [$events[$b]->at->getTimestamp(), $b] <=> [$events[$a]->at->getTimestamp(), $a]);

        return array_map(static fn (int $key): TimelineEntry => $events[$key], $keys);
    }

    /**
     * E-mails (or usernames) of the staff members, by user id.
     *
     * @param list<int|null> $userIds
     *
     * @return array<int, string>
     */
    private function staff(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter($userIds, static fn (?int $id): bool => $id !== null)));
        $staff   = [];

        if ($userIds === []) {
            return [];
        }

        foreach (model(UserModel::class, false)->whereIn('id', $userIds)->findAll() as $user) {
            $staff[(int) $user->id] = (string) ($user->email ?? $user->username ?? $user->id);
        }

        return $staff;
    }

    private static function statusLabel(?string $value): string
    {
        $status = $value === null ? null : Status::tryFrom($value);

        return $status?->label() ?? '—';
    }

    private static function paymentLabel(?string $value): string
    {
        $status = $value === null ? null : PaymentStatus::tryFrom($value);

        return $status?->label() ?? '—';
    }
}
