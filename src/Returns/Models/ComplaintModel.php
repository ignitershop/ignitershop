<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Models;

use CodeIgniter\Model;
use IgniterShop\Returns\Entities\Complaint;

/**
 * Complaints are written by ComplaintService only.
 */
class ComplaintModel extends Model
{
    protected $table          = 'complaints';
    protected $primaryKey     = 'id';
    protected $returnType     = Complaint::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'public_id',
        'number',
        'order_id',
        'order_item_id',
        'sku',
        'item_name',
        'variant_label',
        'description',
        'desired_resolution',
        'photo_path',
        'status',
        'resolution',
        'name',
        'email',
        'locale',
        'ip_address',
        'submitted_at',
        'due_at',
        'resolved_at',
        'status_changed_at',
    ];

    public function findByPublicId(string $publicId): ?Complaint
    {
        if (preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $publicId) !== 1) {
            return null;
        }

        /** @var Complaint|null $complaint */
        $complaint = $this->where('public_id', $publicId)->first();

        return $complaint;
    }

    /**
     * @return list<Complaint>
     */
    public function forOrder(int $orderId): array
    {
        /** @var list<Complaint> $complaints */
        $complaints = $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();

        return $complaints;
    }

    /**
     * One page for the admin list, newest first, with the order number.
     *
     * @return array{complaints: list<Complaint>, total: int}
     */
    public function search(string $status, string $query, int $page, int $perPage): array
    {
        $this->select('complaints.*, orders.number AS order_number')
            ->join('orders', 'orders.id = complaints.order_id');

        if ($status !== '') {
            $this->where('complaints.status', $status);
        }

        if ($query !== '') {
            $this->groupStart()
                ->like('complaints.number', $query, 'after')
                ->orLike('orders.number', $query, 'after')
                ->orLike('complaints.email', mb_strtolower($query))
                ->groupEnd();
        }

        $total = $this->countAllResults(false);

        /** @var list<Complaint> $complaints */
        $complaints = $this->orderBy('complaints.submitted_at', 'DESC')
            ->orderBy('complaints.id', 'DESC')
            ->findAll($perPage, max(0, $page - 1) * $perPage);

        return ['complaints' => $complaints, 'total' => $total];
    }
}
