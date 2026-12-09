<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;

/**
 * One payment attempt or refund through an online gateway.
 *
 * @property int         $amount
 * @property Time|null   $checked_at
 * @property Time|null   $created_at
 * @property string      $currency
 * @property string      $driver
 * @property string|null $error
 * @property string|null $external_id
 * @property int         $id
 * @property string|null $method
 * @property string|null $note
 * @property int         $order_id
 * @property Time|null   $paid_at
 * @property int|null    $parent_id
 * @property string      $payment_method_code
 * @property string|null $raw_status
 * @property string|null $redirect_url
 * @property string      $reference
 * @property Time|null   $refunded_at
 * @property string      $status
 * @property string      $type
 * @property int|null    $user_id
 */
class PaymentTransaction extends Entity
{
    public const string TYPE_PAYMENT     = 'payment';
    public const string TYPE_REFUND      = 'refund';
    public const string STATUS_PENDING   = 'pending';
    public const string STATUS_PAID      = 'paid';
    public const string STATUS_CANCELLED = 'cancelled';
    public const string STATUS_REFUNDED  = 'refunded';
    public const string STATUS_FAILED    = 'failed';

    /**
     * How long a pending refund without an error may still be waiting for
     * the gateway's answer before staff may settle it by hand.
     */
    public const int REFUND_ANSWER_SECONDS = 600;

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'        => 'int',
        'order_id'  => 'int',
        'parent_id' => '?int',
        'user_id'   => '?int',
        'amount'    => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['paid_at', 'refunded_at', 'checked_at', 'created_at', 'updated_at'];

    public function isRefund(): bool
    {
        return $this->type === self::TYPE_REFUND;
    }

    public function isPaid(): bool
    {
        return $this->type === self::TYPE_PAYMENT && $this->status === self::STATUS_PAID;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * A refund the gateway did not report a result for (a timeout, a server
     * error, or a request that never finished), which staff settle by hand
     * after checking the gateway. One still waiting for its answer is not.
     */
    public function isUnsettledRefund(): bool
    {
        if (! $this->isRefund() || ! $this->isPending()) {
            return false;
        }

        $created = $this->created_at;

        return $this->error !== null
            || ($created instanceof Time && $created->getTimestamp() < Time::now()->getTimestamp() - self::REFUND_ANSWER_SECONDS);
    }

    public function statusLabel(): string
    {
        return lang('Orders.transaction.status.' . $this->status);
    }
}
