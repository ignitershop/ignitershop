<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Models;

use CodeIgniter\Model;

/**
 * Products on a list. Written by WishlistService, which checks that the
 * product exists and the variant belongs to it.
 */
class WishlistItemModel extends Model
{
    protected $table          = 'wishlist_items';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'wishlist_id',
        'product_id',
        'variant_id',
    ];
    protected $validationRules = [
        'wishlist_id' => 'required|is_natural_no_zero',
        'product_id'  => 'required|is_natural_no_zero',
        'variant_id'  => 'permit_empty|is_natural_no_zero',
    ];

    /**
     * Product ids on the list, newest first.
     *
     * @return list<int>
     */
    public function productIds(int $wishlistId): array
    {
        $rows = $this->builder()
            ->select('product_id')
            ->where('wishlist_id', $wishlistId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): int => (int) $row['product_id'], $rows);
    }

    public function countFor(int $wishlistId): int
    {
        return $this->builder()->where('wishlist_id', $wishlistId)->countAllResults();
    }

    public function holds(int $wishlistId, int $productId): bool
    {
        return $this->builder()->where('wishlist_id', $wishlistId)->where('product_id', $productId)->countAllResults() > 0;
    }
}
