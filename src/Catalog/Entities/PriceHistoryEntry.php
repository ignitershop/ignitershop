<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;

/**
 * A price a variant had from valid_from until the next entry.
 *
 * @property int  $id
 * @property int  $price_gross
 * @property Time $valid_from
 * @property int  $variant_id
 */
class PriceHistoryEntry extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'          => '?int',
        'variant_id'  => 'int',
        'price_gross' => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['valid_from', 'created_at'];
}
