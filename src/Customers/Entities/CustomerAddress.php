<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;

/**
 * @property string      $city
 * @property string|null $company
 * @property string      $country_code
 * @property Time|null   $created_at
 * @property int         $customer_id
 * @property int|null    $id
 * @property bool        $is_default
 * @property string      $name
 * @property string|null $phone
 * @property string      $street
 * @property string      $type
 * @property Time|null   $updated_at
 * @property string      $zip
 */
class CustomerAddress extends Entity
{
    public const TYPE_BILLING  = 'billing';
    public const TYPE_SHIPPING = 'shipping';
    public const TYPES         = [self::TYPE_BILLING, self::TYPE_SHIPPING];

    protected $casts = [
        'id'          => '?integer',
        'customer_id' => 'integer',
        'is_default'  => 'boolean',
    ];

    public function isBilling(): bool
    {
        return $this->type === self::TYPE_BILLING;
    }

    public function isShipping(): bool
    {
        return $this->type === self::TYPE_SHIPPING;
    }
}
