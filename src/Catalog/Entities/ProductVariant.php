<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Entities;

use CodeIgniter\Entity\Entity;
use IgniterShop\Catalog\Enums\Availability;

/**
 * The thing a customer buys. Prices are gross cents (VAT included).
 * Stock changes only through StockService (stock_on_hand is not in the
 * model's allowed fields).
 *
 * @property bool        $allow_backorder
 * @property string      $availability           see Availability
 * @property int|null    $compare_at_price_gross
 * @property string|null $gtin
 * @property int         $id
 * @property bool        $is_default
 * @property int|null    $lead_time_days         working days a made-to-order variant takes
 * @property int         $position
 * @property int         $price_gross
 * @property int         $product_id
 * @property string      $sku
 * @property int         $stock_on_hand
 * @property bool        $track_stock
 * @property int|null    $weight_g
 */
class ProductVariant extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'                     => '?int',
        'product_id'             => 'int',
        'sku'                    => 'string',
        'price_gross'            => 'int',
        'compare_at_price_gross' => '?int',
        'stock_on_hand'          => 'int',
        'track_stock'            => 'int-bool',
        'allow_backorder'        => 'int-bool',
        'lead_time_days'         => '?int',
        'weight_g'               => '?int',
        'is_default'             => 'int-bool',
        'position'               => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at', 'deleted_at'];

    public function availabilityEnum(): Availability
    {
        return Availability::fromValue($this->attributes['availability'] ?? null);
    }

    /**
     * Made for each order: always purchasable, its stock is not used.
     */
    public function isMadeToOrder(): bool
    {
        return $this->availabilityEnum()->isMadeToOrder();
    }

    /**
     * Ordered only through a customer request (Availability::Personalized).
     */
    public function requiresPersonalization(): bool
    {
        return $this->availabilityEnum()->requiresPersonalization();
    }

    /**
     * Shown as a discount: there is a higher struck-through price.
     */
    public function isDiscounted(): bool
    {
        return $this->compare_at_price_gross !== null && $this->compare_at_price_gross > $this->price_gross;
    }
}
