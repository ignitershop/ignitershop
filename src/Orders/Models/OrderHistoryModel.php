<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Models;

use CodeIgniter\Model;
use IgniterShop\Orders\Entities\OrderHistoryEntry;

/**
 * Append-only: rows are inserted by OrderPlacementService and OrderStatus.
 */
class OrderHistoryModel extends Model
{
    protected $table          = 'order_status_history';
    protected $primaryKey     = 'id';
    protected $returnType     = OrderHistoryEntry::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $updatedField   = '';
    protected $allowedFields  = [
        'order_id',
        'field',
        'from_status',
        'to_status',
        'note',
        'user_id',
    ];

    /**
     * @return list<OrderHistoryEntry>
     */
    public function forOrder(int $orderId): array
    {
        /** @var list<OrderHistoryEntry> $entries */
        $entries = $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();

        return $entries;
    }
}
