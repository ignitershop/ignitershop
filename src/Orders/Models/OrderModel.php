<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;
use IgniterShop\Admin\Libraries\SearchTerm;
use IgniterShop\Orders\Config\SalesStats;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Payments\Services\PaymentService;

/**
 * Orders are written by OrderPlacementService and OrderStatus only; this
 * model is for reading and the plain writes those services make.
 */
class OrderModel extends Model
{
    /**
     * The quick filters of the admin list (admin/orders?quick=…). Each is
     * defined once, in quickFilter(), and the dashboard counts its cards
     * with the same definitions, so a card and the list it opens agree.
     */
    public const array QUICK_FILTERS = ['toProcess', 'toShip', 'unpaid'];

    protected $table          = 'orders';
    protected $primaryKey     = 'id';
    protected $returnType     = Order::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'public_id',
        'number',
        'customer_id',
        'user_id',
        'email',
        'phone',
        'status',
        'payment_status',
        'locale',
        'currency',
        'subtotal_gross',
        'discount_gross',
        'discounts',
        'shipping_gross',
        'payment_fee_gross',
        'total_gross',
        'total_vat',
        'vat_breakdown',
        'seller_vat_payer',
        'billing_address',
        'shipping_address',
        'pickup_point',
        'shipping_method_code',
        'shipping_method_name',
        'tracking_number',
        'tracking_url',
        'payment_method_code',
        'payment_method_name',
        'coupon_code',
        'note',
        'terms_version',
        'terms_accepted_at',
        'ip_address',
        'placed_at',
    ];

    public function findByPublicId(string $publicId): ?Order
    {
        if (preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $publicId) !== 1) {
            return null;
        }

        /** @var Order|null $order */
        $order = $this->where('public_id', $publicId)->first();

        return $order;
    }

    /**
     * Narrows a query on `orders` to one quick filter; an unknown name
     * leaves it as it is.
     *
     * @param list<string> $bankTransferMethods payment method codes paid by bank transfer (SalesStats)
     * @param list<string> $prepaidMethods      payment method codes that must be paid before shipping (PaymentService::prepaymentCodes())
     *
     * @template T of BaseBuilder
     *
     * @param T $builder
     *
     * @return T
     */
    public static function quickFilter(BaseBuilder $builder, string $name, array $bankTransferMethods, array $prepaidMethods): BaseBuilder
    {
        return match ($name) {
            'toProcess' => self::toProcess($builder, $prepaidMethods),
            'toShip'    => self::toShip($builder, $prepaidMethods),
            'unpaid'    => self::unpaidTransfers($builder, $bankTransferMethods),
            default     => $builder,
        };
    }

    /**
     * Pending orders to take on: all of them except a prepaid order whose
     * payment is still pending. A failed payment stays in, so the staff can
     * act on it.
     *
     * @param list<string> $prepaidMethods
     *
     * @template T of BaseBuilder
     *
     * @param T $builder
     *
     * @return T
     */
    public static function toProcess(BaseBuilder $builder, array $prepaidMethods): BaseBuilder
    {
        $builder->where('orders.status', Status::Pending->value);

        return self::exceptUnpaidPrepaid($builder, $prepaidMethods, [PaymentStatus::Pending]);
    }

    /**
     * Orders paid by bank transfer that still wait for the money and are
     * not cancelled.
     *
     * @param list<string> $bankTransferMethods
     *
     * @template T of BaseBuilder
     *
     * @param T $builder
     *
     * @return T
     */
    public static function unpaidTransfers(BaseBuilder $builder, array $bankTransferMethods): BaseBuilder
    {
        if ($bankTransferMethods === []) {
            return $builder->where('1 = 0', null, false);
        }

        return $builder->whereIn('orders.payment_method_code', $bankTransferMethods)
            ->where('orders.payment_status', PaymentStatus::Pending->value)
            ->where('orders.status !=', Status::Cancelled->value);
    }

    /**
     * Orders that can go out: pending or processing, and not a prepaid
     * order whose payment is still pending or has failed (paid, authorized,
     * or paid another way such as on delivery).
     *
     * @param list<string> $prepaidMethods
     *
     * @template T of BaseBuilder
     *
     * @param T $builder
     *
     * @return T
     */
    public static function toShip(BaseBuilder $builder, array $prepaidMethods): BaseBuilder
    {
        $builder->whereIn('orders.status', [Status::Pending->value, Status::Processing->value]);

        return self::exceptUnpaidPrepaid($builder, $prepaidMethods, [PaymentStatus::Pending, PaymentStatus::Failed]);
    }

    /**
     * One page of orders for the admin list, newest first.
     *
     * @param array{status?: string, payment_status?: string, q?: string, quick?: string} $filters
     *
     * @return array{orders: list<Order>, total: int}
     */
    public function search(array $filters, int $page, int $perPage): array
    {
        $this->applyFilters($filters);
        $total = $this->countAllResults(false);

        /** @var list<Order> $orders */
        $orders = $this->orderBy('placed_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll($perPage, max(0, $page - 1) * $perPage);

        return ['orders' => $orders, 'total' => $total];
    }

    /**
     * How many orders each quick filter of the admin list matches.
     *
     * @return array<string, int>
     */
    public function quickFilterCounts(): array
    {
        $methods = config(SalesStats::class)->bankTransferMethods;
        $prepaid = (new PaymentService())->prepaymentCodes();
        $counts  = [];

        foreach (self::QUICK_FILTERS as $name) {
            $counts[$name] = self::quickFilter($this->db->table($this->table), $name, $methods, $prepaid)->countAllResults();
        }

        return $counts;
    }

    /**
     * Leaves out the orders of prepaid methods in one of the payment
     * statuses.
     *
     * @param list<string>        $prepaidMethods
     * @param list<PaymentStatus> $statuses
     *
     * @template T of BaseBuilder
     *
     * @param T $builder
     *
     * @return T
     */
    private static function exceptUnpaidPrepaid(BaseBuilder $builder, array $prepaidMethods, array $statuses): BaseBuilder
    {
        if ($prepaidMethods === []) {
            return $builder;
        }

        return $builder->groupStart()
            ->whereNotIn('orders.payment_method_code', $prepaidMethods)
            ->orWhereNotIn('orders.payment_status', array_map(static fn (PaymentStatus $status): string => $status->value, $statuses))
            ->groupEnd();
    }

    /**
     * @param array{status?: string, payment_status?: string, q?: string, quick?: string} $filters
     */
    private function applyFilters(array $filters): void
    {
        if (($filters['quick'] ?? '') !== '') {
            self::quickFilter($this->builder(), $filters['quick'], config(SalesStats::class)->bankTransferMethods, (new PaymentService())->prepaymentCodes());
        }

        if (($filters['status'] ?? '') !== '') {
            $this->where('orders.status', $filters['status']);
        }

        if (($filters['payment_status'] ?? '') !== '') {
            $this->where('orders.payment_status', $filters['payment_status']);
        }

        // Like the admin's global search (OrderSearchProvider): every word
        // matches the number, the e-mail or the customer's name or company.
        foreach (SearchTerm::words($filters['q'] ?? '') as $word) {
            $like = SearchTerm::like($word);

            $this->groupStart()
                ->like('orders.number', $like, 'after')
                ->orLike('orders.email', SearchTerm::like(mb_strtolower($word)))
                ->orWhereIn('orders.customer_id', static fn (BaseBuilder $customers): BaseBuilder => $customers
                    ->select('id')
                    ->from('customers')
                    ->groupStart()
                    ->like('first_name', $like)
                    ->orLike('last_name', $like)
                    ->orLike('company_name', $like)
                    ->groupEnd())
                ->groupEnd();
        }
    }
}
