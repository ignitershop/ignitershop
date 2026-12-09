<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Shipping\Data\PickupPoint;

/**
 * A shopping cart. Only `public_id` (a ULID) is ever shown to the browser;
 * the numeric id stays on the server.
 *
 * @property array<string, string>|null $billing_address
 * @property string|null                $coupon_code
 * @property int|null                   $customer_id
 * @property string|null                $email
 * @property int                        $id
 * @property string|null                $locale
 * @property Time|null                  $marketing_consent_at
 * @property int|null                   $order_id
 * @property string|null                $payment_method_code
 * @property array<string, string>|null $pickup_point
 * @property string                     $public_id
 * @property int                        $reminder_count
 * @property Time|null                  $reminder_sent_at
 * @property array<string, string>|null $shipping_address
 * @property string|null                $shipping_method_code
 * @property int|null                   $user_id
 */
class Cart extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'                   => '?int',
        'public_id'            => 'string',
        'customer_id'          => '?int',
        'user_id'              => '?int',
        'email'                => '?string',
        'locale'               => '?string',
        'coupon_code'          => '?string',
        'shipping_method_code' => '?string',
        'payment_method_code'  => '?string',
        'shipping_address'     => '?json-array',
        'billing_address'      => '?json-array',
        'pickup_point'         => '?json-array',
        'order_id'             => '?int',
        'reminder_count'       => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['marketing_consent_at', 'reminder_sent_at', 'created_at', 'updated_at'];

    /**
     * A cart turned into an order is closed and can no longer change.
     */
    public function isOrdered(): bool
    {
        return $this->order_id !== null;
    }

    public function hasMarketingConsent(): bool
    {
        return $this->marketing_consent_at !== null;
    }

    public function belongsToUser(): bool
    {
        return $this->user_id !== null;
    }

    /**
     * ISO country of the shipping address, if one is set.
     */
    public function shippingCountry(): ?string
    {
        $address = $this->shipping_address;
        $country = is_array($address) ? ($address['country_code'] ?? null) : null;

        return is_string($country) && $country !== '' ? $country : null;
    }

    /**
     * The pickup point chosen for the cart's shipping method (keys of
     * CartService::PICKUP_POINT_RULES), or null.
     */
    public function pickupPoint(): ?PickupPoint
    {
        $point = $this->pickup_point;

        return is_array($point) ? PickupPoint::fromArray($point) : null;
    }

    /**
     * Code of the shipping method the pickup point was chosen for.
     */
    public function pickupPointMethodCode(): ?string
    {
        $point = $this->pickup_point;
        $code  = is_array($point) ? ($point['shipping_method_code'] ?? null) : null;

        return is_string($code) ? $code : null;
    }
}
