<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Entities;

use CodeIgniter\Entity\Entity;

/**
 * One variant in a cart, or an accepted made-to-measure quote (inquiry_id
 * set, variant_id null). No price: totals are always recomputed.
 *
 * @property int      $cart_id
 * @property int      $id
 * @property int|null $inquiry_id
 * @property int      $quantity
 * @property int|null $variant_id
 */
class CartItem extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'         => '?int',
        'cart_id'    => 'int',
        'variant_id' => '?int',
        'inquiry_id' => '?int',
        'quantity'   => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];

    /**
     * A quote line: its price and quantity come from the quote.
     */
    public function isInquiry(): bool
    {
        return $this->inquiry_id !== null;
    }
}
