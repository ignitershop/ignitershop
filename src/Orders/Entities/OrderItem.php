<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Entities;

use CodeIgniter\Entity\Entity;

/**
 * A line of an order, copied from the catalog when the order was placed.
 *
 * @property int         $discount_gross     what order discounts took off the line
 * @property int         $id
 * @property int|null    $inquiry_id         the made-to-measure quote the line was ordered from
 * @property bool        $is_made_to_measure excluded from the right of withdrawal
 * @property int|null    $lead_time_days     working days a made-to-order line took when ordered
 * @property int         $line_total_gross
 * @property int         $line_vat
 * @property string      $name
 * @property int         $order_id
 * @property string|null $personalization    e.g. a text to print, verbatim
 * @property int         $quantity
 * @property string      $sku
 * @property bool        $stock_deducted
 * @property int         $unit_price_gross
 * @property int|null    $variant_id
 * @property string|null $variant_label
 * @property string|null $vat_rate           null when the seller was not a VAT payer
 */
class OrderItem extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'                 => 'int',
        'order_id'           => 'int',
        'variant_id'         => '?int',
        'unit_price_gross'   => 'int',
        'quantity'           => 'int',
        'line_total_gross'   => 'int',
        'line_vat'           => 'int',
        'discount_gross'     => 'int',
        'stock_deducted'     => 'bool',
        'is_made_to_measure' => 'bool',
        'lead_time_days'     => '?int',
        'inquiry_id'         => '?int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];
}
