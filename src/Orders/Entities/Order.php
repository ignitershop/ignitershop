<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Shipping\Data\PickupPoint;

/**
 * A placed order. Only `public_id` (a ULID) and the signed order URL ever
 * leave the server; the numeric id is internal.
 *
 * Amounts are gross cents. `seller_vat_payer` keeps whether the seller
 * was a VAT payer when the order was placed; when not, the order has no VAT
 * (total_vat 0, an empty breakdown) and shows the non-payer note instead.
 *
 * @property array<string, string>                                     $billing_address
 * @property string|null                                               $coupon_code
 * @property Time|null                                                 $created_at
 * @property string                                                    $currency             ISO 4217 code the order was placed in
 * @property int                                                       $customer_id
 * @property int                                                       $discount_gross
 * @property list<array<string, mixed>>|null                           $discounts            applied discounts, see CartTotals::$discounts
 * @property string                                                    $email
 * @property int                                                       $id
 * @property string|null                                               $ip_address
 * @property string                                                    $locale
 * @property string|null                                               $note
 * @property string                                                    $number
 * @property int                                                       $payment_fee_gross
 * @property string                                                    $payment_method_code
 * @property string                                                    $payment_method_name
 * @property string                                                    $payment_status
 * @property string|null                                               $phone
 * @property array<string, string>|null                                $pickup_point
 * @property Time                                                      $placed_at
 * @property string                                                    $public_id
 * @property bool                                                      $seller_vat_payer
 * @property array<string, string>|null                                $shipping_address
 * @property int                                                       $shipping_gross
 * @property string                                                    $shipping_method_code
 * @property string                                                    $shipping_method_name
 * @property string                                                    $status
 * @property int                                                       $subtotal_gross
 * @property Time                                                      $terms_accepted_at
 * @property string                                                    $terms_version
 * @property int                                                       $total_gross
 * @property int                                                       $total_vat
 * @property string|null                                               $tracking_number
 * @property string|null                                               $tracking_url
 * @property Time|null                                                 $updated_at
 * @property int|null                                                  $user_id
 * @property list<array{rate: string, gross: int, net: int, vat: int}> $vat_breakdown
 */
class Order extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'                => 'int',
        'customer_id'       => 'int',
        'user_id'           => '?int',
        'subtotal_gross'    => 'int',
        'discount_gross'    => 'int',
        'discounts'         => '?json-array',
        'shipping_gross'    => 'int',
        'payment_fee_gross' => 'int',
        'total_gross'       => 'int',
        'total_vat'         => 'int',
        'seller_vat_payer'  => 'bool',
        'vat_breakdown'     => 'json-array',
        'billing_address'   => 'json-array',
        'shipping_address'  => '?json-array',
        'pickup_point'      => '?json-array',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['placed_at', 'terms_accepted_at', 'created_at', 'updated_at'];

    public function status(): Status
    {
        return Status::from($this->status);
    }

    public function paymentStatus(): PaymentStatus
    {
        return PaymentStatus::from($this->payment_status);
    }

    /**
     * Whether the order was placed with VAT: show VAT lines, or the note
     * that the seller is not a VAT payer.
     */
    public function sellerIsVatPayer(): bool
    {
        // Not loaded or not set yet: the column default, a VAT payer.
        $value = $this->attributes['seller_vat_payer'] ?? null;

        return $value === null || (bool) $value;
    }

    /**
     * The pickup point the parcel goes to (snapshot of a PickupPoint), or
     * null for delivery to an address.
     */
    public function pickupPoint(): ?PickupPoint
    {
        $point = $this->attributes['pickup_point'] ?? null;
        $point = is_string($point) ? json_decode($point, true) : $point;

        return is_array($point) ? PickupPoint::fromArray($point) : null;
    }

    public function isPaid(): bool
    {
        return $this->paymentStatus() === PaymentStatus::Paid;
    }

    public function isCancelled(): bool
    {
        return $this->status() === Status::Cancelled;
    }

    /**
     * Whether the customer still has to pay: not paid, not cancelled.
     */
    public function awaitsPayment(): bool
    {
        return $this->paymentStatus() === PaymentStatus::Pending && ! $this->isCancelled();
    }

    /**
     * Whether staff may still edit the contact details and addresses: not
     * once the parcel is on its way, and not for a closed order.
     */
    public function contactIsEditable(): bool
    {
        return in_array($this->status(), [Status::Pending, Status::Processing], true);
    }

    public function belongsToUser(?int $userId): bool
    {
        return $userId !== null && $this->user_id === $userId;
    }
}
