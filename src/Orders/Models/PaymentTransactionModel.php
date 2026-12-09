<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Models;

use CodeIgniter\Model;
use IgniterShop\Orders\Entities\PaymentTransaction;

class PaymentTransactionModel extends Model
{
    protected $table          = 'payment_transactions';
    protected $primaryKey     = 'id';
    protected $returnType     = PaymentTransaction::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'order_id',
        'type',
        'parent_id',
        'payment_method_code',
        'driver',
        'external_id',
        'reference',
        'amount',
        'currency',
        'status',
        'raw_status',
        'method',
        'redirect_url',
        'note',
        'error',
        'user_id',
        'paid_at',
        'refunded_at',
        'checked_at',
    ];

    /**
     * Payments and refunds of the order, oldest first.
     *
     * @return list<PaymentTransaction>
     */
    public function forOrder(int $orderId): array
    {
        /** @var list<PaymentTransaction> $rows */
        $rows = $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();

        return $rows;
    }

    public function findPayment(string $paymentMethodCode, string $externalId): ?PaymentTransaction
    {
        /** @var PaymentTransaction|null $row */
        $row = $this->where('payment_method_code', $paymentMethodCode)
            ->where('external_id', $externalId)
            ->where('type', PaymentTransaction::TYPE_PAYMENT)
            ->first();

        return $row;
    }

    /**
     * The order's newest payment attempt.
     */
    public function latestPayment(int $orderId): ?PaymentTransaction
    {
        /** @var PaymentTransaction|null $row */
        $row = $this->where('order_id', $orderId)
            ->where('type', PaymentTransaction::TYPE_PAYMENT)
            ->orderBy('id', 'DESC')
            ->first();

        return $row;
    }

    /**
     * The order's paid payment attempts, oldest first.
     *
     * @return list<PaymentTransaction>
     */
    public function paidPayments(int $orderId): array
    {
        /** @var list<PaymentTransaction> $rows */
        $rows = $this->where('order_id', $orderId)
            ->where('type', PaymentTransaction::TYPE_PAYMENT)
            ->where('status', PaymentTransaction::STATUS_PAID)
            ->orderBy('id', 'ASC')
            ->findAll();

        return $rows;
    }

    /**
     * What refunds of the payment have taken or are taking back: refunded
     * and still pending ones.
     */
    public function refundedAmount(int $paymentId): int
    {
        $row = $this->selectSum('amount', 'total')
            ->where('parent_id', $paymentId)
            ->where('type', PaymentTransaction::TYPE_REFUND)
            ->whereIn('status', [PaymentTransaction::STATUS_PENDING, PaymentTransaction::STATUS_REFUNDED])
            ->asArray()
            ->first();

        return is_array($row) ? (int) ($row['total'] ?? 0) : 0;
    }
}
