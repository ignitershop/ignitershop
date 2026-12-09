<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Models;

use CodeIgniter\Model;
use IgniterShop\Orders\Entities\Payment;

class PaymentModel extends Model
{
    protected $table          = 'payments';
    protected $primaryKey     = 'id';
    protected $returnType     = Payment::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'order_id',
        'payment_method_code',
        'type',
        'parent_id',
        'amount',
        'status',
        'provider_reference',
        'payload',
    ];

    /**
     * @return list<Payment>
     */
    public function forOrder(int $orderId): array
    {
        /** @var list<Payment> $payments */
        $payments = $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();

        return $payments;
    }

    /**
     * The order's first payment (not a refund), the one placing created.
     */
    public function firstPayment(int $orderId): ?Payment
    {
        /** @var Payment|null $payment */
        $payment = $this->where('order_id', $orderId)
            ->where('type', Payment::TYPE_PAYMENT)
            ->orderBy('id', 'ASC')
            ->first();

        return $payment;
    }
}
