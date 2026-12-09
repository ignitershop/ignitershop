<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Models;

use CodeIgniter\Model;
use IgniterShop\Orders\Entities\OrderNote;

/**
 * Written by IgniterShop\Orders\Services\OrderNotes and OrderContact only.
 */
class OrderNoteModel extends Model
{
    protected $table          = 'order_notes';
    protected $primaryKey     = 'id';
    protected $returnType     = OrderNote::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'order_id',
        'user_id',
        'type',
        'body',
    ];

    /**
     * @return list<OrderNote>
     */
    public function forOrder(int $orderId): array
    {
        /** @var list<OrderNote> $notes */
        $notes = $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();

        return $notes;
    }
}
