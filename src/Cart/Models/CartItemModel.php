<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Models;

use CodeIgniter\Model;
use IgniterShop\Cart\Entities\CartItem;
use IgniterShop\Cart\Libraries\StockPolicy;

class CartItemModel extends Model
{
    protected $table         = 'cart_items';
    protected $primaryKey    = 'id';
    protected $returnType    = CartItem::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'cart_id',
        'variant_id',
        'inquiry_id',
        'quantity',
    ];
    protected $validationRules = [
        'id'         => 'permit_empty|is_natural_no_zero',
        'cart_id'    => 'required|is_natural_no_zero',
        'variant_id' => 'permit_empty|is_natural_no_zero',
        'inquiry_id' => 'permit_empty|is_natural_no_zero',
        'quantity'   => ['label' => 'Cart.fields.quantity', 'rules' => 'required|is_natural_no_zero|less_than_equal_to[' . StockPolicy::MAX_QUANTITY . ']'],
    ];

    /**
     * An item, but only when it is in the given cart. Ids posted by the
     * browser are always looked up through this, never on their own.
     */
    public function findInCart(int $cartId, int $itemId): ?CartItem
    {
        /** @var CartItem|null $item */
        $item = $this->where('cart_id', $cartId)->where('id', $itemId)->first();

        return $item;
    }

    public function findByVariant(int $cartId, int $variantId): ?CartItem
    {
        /** @var CartItem|null $item */
        $item = $this->where('cart_id', $cartId)->where('variant_id', $variantId)->first();

        return $item;
    }

    public function findByInquiry(int $cartId, int $inquiryId): ?CartItem
    {
        /** @var CartItem|null $item */
        $item = $this->where('cart_id', $cartId)->where('inquiry_id', $inquiryId)->first();

        return $item;
    }

    /**
     * @return list<CartItem>
     */
    public function forCart(int $cartId): array
    {
        /** @var list<CartItem> $items */
        $items = $this->where('cart_id', $cartId)->orderBy('id', 'ASC')->findAll();

        return $items;
    }
}
