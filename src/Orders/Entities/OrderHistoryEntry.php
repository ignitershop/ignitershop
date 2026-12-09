<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;

/**
 * One change of an order's status (field `status`) or payment status
 * (field `payment_status`).
 *
 * @property Time|null   $created_at
 * @property string      $field
 * @property string|null $from_status
 * @property int         $id
 * @property string|null $note
 * @property int         $order_id
 * @property string      $to_status
 * @property int|null    $user_id
 */
class OrderHistoryEntry extends Entity
{
    public const string FIELD_STATUS         = 'status';
    public const string FIELD_PAYMENT_STATUS = 'payment_status';

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'       => 'int',
        'order_id' => 'int',
        'user_id'  => '?int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at'];
}
