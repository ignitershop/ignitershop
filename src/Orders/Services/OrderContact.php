<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderNote;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\OrderNoteModel;

/**
 * Staff edit the contact details (e-mail, phone) and the addresses of an
 * order that has not been shipped yet (Order::contactIsEditable()).
 *
 * The input is validated by the caller (OrderContactForm). A change writes
 * a `contact` row to the order's notes, listing the changed parts (shown in
 * the timeline), an audit entry with the changed fields but not their
 * values (personal data), and fires `order.contactUpdated` (Order, list of
 * changed parts). Saving the same values changes nothing.
 *
 * @internal
 */
final readonly class OrderContact
{
    use RunsInTransaction;

    /**
     * Parts of an order the form changes, in the order they are listed.
     */
    public const array PARTS = ['email', 'phone', 'billing_address', 'shipping_address'];

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private OrderModel $orders;
    private OrderNoteModel $notes;

    public function __construct()
    {
        $this->db     = db_connect();
        $this->orders = model(OrderModel::class, false);
        $this->notes  = model(OrderNoteModel::class, false);
    }

    /**
     * @param array<string, string> $input normalised, validated OrderContactForm input
     *
     * @return list<string> the changed parts (PARTS), empty when nothing changed
     *
     * @throws OrderException when the order can no longer be edited
     */
    public function update(Order $order, array $input, ?int $userId): array
    {
        if (! $order->contactIsEditable()) {
            throw OrderException::withErrors(['order' => lang('Orders.contact.locked')]);
        }

        $before = [
            'email'            => $order->email,
            'phone'            => (string) $order->phone,
            'billing_address'  => $order->billing_address,
            'shipping_address' => $order->shipping_address,
        ];
        $after = [
            'email'            => $input['email'] ?? '',
            'phone'            => $input['phone'] ?? '',
            'billing_address'  => $this->billing($order->billing_address, $input),
            'shipping_address' => $order->shipping_address === null ? null : $this->shipping($order->shipping_address, $input),
        ];
        $changed = array_values(array_filter(self::PARTS, static fn (string $part): bool => self::comparable($before[$part]) !== self::comparable($after[$part])));

        if ($changed === []) {
            return [];
        }

        $this->transaction($this->db, function () use ($order, $after, $changed, $userId): void {
            $this->orders->update($order->id, [
                'email'            => $after['email'],
                'phone'            => $after['phone'],
                'billing_address'  => json_encode($after['billing_address'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'shipping_address' => $after['shipping_address'] === null ? null : json_encode($after['shipping_address'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $this->notes->insert([
                'order_id' => $order->id,
                'user_id'  => $userId,
                'type'     => OrderNote::TYPE_CONTACT,
                'body'     => implode(',', $changed),
            ]);
        });

        (new AuditLogger())->log('order.contact', 'order', $order->id, AuditLogger::withoutValues(AuditLogger::diff(self::flatten($before), self::flatten($after))), $userId);

        $updated = $this->orders->find($order->id);
        assert($updated instanceof Order);

        Events::trigger('order.contactUpdated', $updated, $changed);

        return $changed;
    }

    /**
     * @param array<string, string> $address
     * @param array<string, string> $input
     *
     * @return array<string, string>
     */
    private function billing(array $address, array $input): array
    {
        foreach (['name', 'company', 'street', 'city', 'zip', 'country_code'] as $field) {
            $address[$field] = $input['billing_' . $field] ?? '';
        }

        foreach (['company_id', 'tax_id', 'vat_id'] as $field) {
            $address[$field] = $input[$field] ?? '';
        }

        $address['phone'] = $input['phone'] ?? '';

        return $address;
    }

    /**
     * @param array<string, string> $address
     * @param array<string, string> $input
     *
     * @return array<string, string>
     */
    private function shipping(array $address, array $input): array
    {
        foreach (['name', 'company', 'street', 'city', 'zip', 'country_code'] as $field) {
            $address[$field] = $input['shipping_' . $field] ?? '';
        }

        $address['phone'] = $input['shipping_phone'] ?? '';

        return $address;
    }

    /**
     * A value as compared for changes: an address without its empty fields
     * and in key order, so a field that was missing and is still empty is
     * no change.
     *
     * @param array<string, string>|string|null $value
     *
     * @return array<string, string>|string|null
     */
    private static function comparable(array|string|null $value): array|string|null
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_filter(array_map(strval(...), $value), static fn (string $field): bool => $field !== '');
        ksort($value);

        return $value;
    }

    /**
     * @param array<string, array<string, string>|string|null> $values
     *
     * @return array<string, string>
     */
    private static function flatten(array $values): array
    {
        $flat = [];

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $field => $fieldValue) {
                    $flat[$key . '.' . $field] = (string) $fieldValue;
                }
            } else {
                $flat[$key] = (string) $value;
            }
        }

        return $flat;
    }
}
