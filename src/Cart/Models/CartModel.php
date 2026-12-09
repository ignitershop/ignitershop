<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Models;

use CodeIgniter\Model;
use IgniterShop\Cart\Entities\Cart;

/**
 * Write to carts through CartService; this model is for reading and the
 * plain updates the service makes.
 */
class CartModel extends Model
{
    protected $table          = 'carts';
    protected $primaryKey     = 'id';
    protected $returnType     = Cart::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'public_id',
        'customer_id',
        'user_id',
        'email',
        'locale',
        'marketing_consent_at',
        'coupon_code',
        'shipping_method_code',
        'payment_method_code',
        'shipping_address',
        'billing_address',
        'pickup_point',
        'order_id',
    ];
    protected $validationRules = [
        'id'                   => 'permit_empty|is_natural_no_zero',
        'public_id'            => 'required|exact_length[26]|regex_match[/^[0-9A-HJKMNP-TV-Z]{26}$/]|is_unique[carts.public_id,id,{id}]',
        'customer_id'          => 'permit_empty|is_natural_no_zero',
        'user_id'              => 'permit_empty|is_natural_no_zero',
        'email'                => ['label' => 'Cart.fields.email', 'rules' => 'permit_empty|max_length[254]|valid_email'],
        'locale'               => 'permit_empty|max_length[10]|alpha_dash',
        'marketing_consent_at' => 'permit_empty|valid_date',
        'coupon_code'          => ['label' => 'Cart.fields.coupon_code', 'rules' => 'permit_empty|max_length[64]|regex_match[/^[A-Za-z0-9_-]+$/]'],
        'shipping_method_code' => 'permit_empty|max_length[64]|alpha_dash',
        'payment_method_code'  => 'permit_empty|max_length[64]|alpha_dash',
        'shipping_address'     => 'permit_empty|valid_json',
        'billing_address'      => 'permit_empty|valid_json',
        'pickup_point'         => 'permit_empty|valid_json',
        'order_id'             => 'permit_empty|is_natural_no_zero',
    ];

    /**
     * A cart that is still open (not turned into an order) by its ULID.
     */
    public function findOpenByPublicId(string $publicId): ?Cart
    {
        /** @var Cart|null $cart */
        $cart = $this->where('public_id', $publicId)->where('order_id')->first();

        return $cart;
    }

    /**
     * The user's most recently touched open cart.
     */
    public function findOpenForUser(int $userId): ?Cart
    {
        /** @var Cart|null $cart */
        $cart = $this->where('user_id', $userId)
            ->where('order_id')
            ->orderBy('updated_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();

        return $cart;
    }
}
