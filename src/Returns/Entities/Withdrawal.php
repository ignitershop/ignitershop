<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Returns\Enums\WithdrawalStatus;

/**
 * A withdrawal from the contract. `items` is a copy of the withdrawn
 * order lines; `iban_encrypted` is the refund account, encrypted
 * (IbanCipher), null when the refund goes back to the card or none is due.
 *
 * @property Time|null                                                                                                                                          $created_at
 * @property string                                                                                                                                             $email
 * @property string|null                                                                                                                                        $iban_encrypted
 * @property int                                                                                                                                                $id
 * @property string|null                                                                                                                                        $ip_address
 * @property list<array{order_item_id: int, sku: string, name: string, variant_label: string|null, quantity: int, unit_price_gross: int, discount_gross?: int}> $items
 * @property string                                                                                                                                             $locale
 * @property string                                                                                                                                             $name
 * @property int                                                                                                                                                $order_id
 * @property string|null                                                                                                                                        $order_number      joined in admin lists
 * @property string                                                                                                                                             $public_id
 * @property string|null                                                                                                                                        $reason
 * @property string|null                                                                                                                                        $resolution
 * @property string                                                                                                                                             $status
 * @property Time|null                                                                                                                                          $status_changed_at
 * @property Time                                                                                                                                               $submitted_at
 * @property Time|null                                                                                                                                          $updated_at
 */
class Withdrawal extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'       => 'int',
        'order_id' => 'int',
        'items'    => 'json-array',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['submitted_at', 'status_changed_at', 'created_at', 'updated_at'];

    public function status(): WithdrawalStatus
    {
        return WithdrawalStatus::from($this->status);
    }

    /**
     * Gross value of the withdrawn items as paid, in cents: their price
     * less their share of the order's discounts.
     */
    public function itemsTotal(): int
    {
        $total = 0;

        foreach ($this->items as $item) {
            $total += (int) $item['unit_price_gross'] * (int) $item['quantity'] - (int) ($item['discount_gross'] ?? 0);
        }

        return $total;
    }
}
