<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Models;

use CodeIgniter\Model;
use IgniterShop\Returns\Entities\Withdrawal;

/**
 * Withdrawals are written by WithdrawalService only.
 */
class WithdrawalModel extends Model
{
    protected $table          = 'withdrawals';
    protected $primaryKey     = 'id';
    protected $returnType     = Withdrawal::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'public_id',
        'order_id',
        'status',
        'items',
        'reason',
        'iban_encrypted',
        'name',
        'email',
        'locale',
        'ip_address',
        'submitted_at',
        'resolution',
        'status_changed_at',
    ];

    public function findByPublicId(string $publicId): ?Withdrawal
    {
        if (preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $publicId) !== 1) {
            return null;
        }

        /** @var Withdrawal|null $withdrawal */
        $withdrawal = $this->where('public_id', $publicId)->first();

        return $withdrawal;
    }

    /**
     * @return list<Withdrawal>
     */
    public function forOrder(int $orderId): array
    {
        /** @var list<Withdrawal> $withdrawals */
        $withdrawals = $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();

        return $withdrawals;
    }

    /**
     * One page for the admin list, newest first, with the order number.
     *
     * @return array{withdrawals: list<Withdrawal>, total: int}
     */
    public function search(string $status, int $page, int $perPage): array
    {
        $this->select('withdrawals.*, orders.number AS order_number')
            ->join('orders', 'orders.id = withdrawals.order_id');

        if ($status !== '') {
            $this->where('withdrawals.status', $status);
        }

        $total = $this->countAllResults(false);

        /** @var list<Withdrawal> $withdrawals */
        $withdrawals = $this->orderBy('withdrawals.submitted_at', 'DESC')
            ->orderBy('withdrawals.id', 'DESC')
            ->findAll($perPage, max(0, $page - 1) * $perPage);

        return ['withdrawals' => $withdrawals, 'total' => $total];
    }
}
