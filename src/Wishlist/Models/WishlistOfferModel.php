<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Models;

use CodeIgniter\Model;

/**
 * Discount offers made from the wishlist insights (WishlistOffers).
 */
class WishlistOfferModel extends Model
{
    protected $table          = 'wishlist_offers';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'product_id',
        'discount_id',
        'emailed',
        'created_by',
    ];
    protected $validationRules = [
        'product_id'  => 'required|is_natural_no_zero',
        'discount_id' => 'required|is_natural_no_zero',
        'emailed'     => 'permit_empty|in_list[0,1]',
        'created_by'  => 'permit_empty|is_natural_no_zero',
    ];

    /**
     * The latest offers of a product, newest first, with their coupon.
     *
     * @return list<array{id: int, code: string|null, created_at: string|null, emailed: int, recipients: int, sent: int}>
     */
    public function latestFor(int $productId, int $limit = 5): array
    {
        $rows = $this->db->table('wishlist_offers o')
            ->select('o.id, o.emailed, o.created_at, d.code')
            ->select('(SELECT COUNT(*) FROM ' . $this->db->prefixTable('wishlist_offer_recipients') . ' r WHERE r.offer_id = o.id) AS recipients', false)
            ->select('(SELECT COUNT(*) FROM ' . $this->db->prefixTable('wishlist_offer_recipients') . ' r WHERE r.offer_id = o.id AND r.sent_at IS NOT NULL) AS sent', false)
            ->join('discounts d', 'd.id = o.discount_id')
            ->where('o.product_id', $productId)
            ->orderBy('o.id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'id'         => (int) $row['id'],
            'code'       => $row['code'] === null ? null : (string) $row['code'],
            'created_at' => $row['created_at'] === null ? null : (string) $row['created_at'],
            'emailed'    => (int) $row['emailed'],
            'recipients' => (int) $row['recipients'],
            'sent'       => (int) $row['sent'],
        ], $rows);
    }
}
