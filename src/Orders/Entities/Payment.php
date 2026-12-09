<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Enums\PaymentStatus;

/**
 * A payment (or refund) of an order. `payload` keeps what the payment
 * driver returned when the payment was started, e.g. the bank transfer
 * details: {type, message_key, details, redirect_url}.
 *
 * @property int                       $amount
 * @property Time|null                 $created_at
 * @property int                       $id
 * @property int                       $order_id
 * @property int|null                  $parent_id
 * @property array<string, mixed>|null $payload
 * @property string                    $payment_method_code
 * @property string|null               $provider_reference
 * @property string                    $status
 * @property string                    $type
 */
class Payment extends Entity
{
    public const string TYPE_PAYMENT = 'payment';
    public const string TYPE_REFUND  = 'refund';

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'        => 'int',
        'order_id'  => 'int',
        'parent_id' => '?int',
        'amount'    => 'int',
        'payload'   => '?json-array',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['created_at', 'updated_at'];

    public function paymentStatus(): PaymentStatus
    {
        return PaymentStatus::from($this->status);
    }

    /**
     * Offline instructions to show the customer: the language key of the
     * text and the details (iban, reference, amount_gross, …).
     *
     * @return array{message_key: string, details: array<string, int|string>}|null
     */
    public function instructions(): ?array
    {
        $payload = $this->payload;

        if (! is_array($payload) || ($payload['type'] ?? null) !== 'offline' || ! is_string($payload['message_key'] ?? null)) {
            return null;
        }

        $details = is_array($payload['details'] ?? null) ? $payload['details'] : [];

        /** @var array<string, int|string> $details */
        return ['message_key' => $payload['message_key'], 'details' => $details];
    }
}
