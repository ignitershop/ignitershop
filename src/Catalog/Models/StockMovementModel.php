<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Models;

use CodeIgniter\Model;
use IgniterShop\Catalog\Entities\StockMovement;

/**
 * Append-only: rows are written by IgniterShop\Catalog\Services\StockService
 * and never edited.
 */
class StockMovementModel extends Model
{
    protected $table         = 'stock_movements';
    protected $primaryKey    = 'id';
    protected $returnType    = StockMovement::class;
    protected $useTimestamps = true;
    protected $updatedField  = '';
    protected $allowedFields = [
        'variant_id',
        'change',
        'stock_after',
        'reason',
        'reference_type',
        'reference_id',
        'reference_label',
        'note',
        'user_id',
    ];

    /**
     * The latest movements of a variant, newest first.
     *
     * @return list<StockMovement>
     */
    public function latestFor(int $variantId, int $limit = 50): array
    {
        /** @var list<StockMovement> $movements */
        $movements = $this->where('variant_id', $variantId)
            ->orderBy('id', 'DESC')
            ->findAll($limit);

        return $movements;
    }

    /**
     * The latest movements of a product's variants, newest first.
     *
     * @return list<StockMovement>
     */
    public function latestForProduct(int $productId, int $limit = 10): array
    {
        /** @var list<StockMovement> $movements */
        $movements = $this->select('stock_movements.*')
            ->join('product_variants', 'product_variants.id = stock_movements.variant_id')
            ->where('product_variants.product_id', $productId)
            ->orderBy('stock_movements.id', 'DESC')
            ->findAll($limit);

        return $movements;
    }
}
