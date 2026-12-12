<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use Config\App;
use IgniterShop\Admin\Contracts\DashboardStatsProviderInterface;
use IgniterShop\Admin\Data\DashboardOrder;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Config\SalesStats;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Payments\Services\PaymentService;
use Override;

/**
 * Figures of the admin dashboard, registered as its stats provider
 * (IgniterShop\Admin\Config\Dashboard::$statsProvider) from this domain's
 * Registrar. What it counts is set in SalesStats.
 *
 * Rules, also stated on the page:
 *
 * - Money is summed in integer cents. Revenue is the order total incl. VAT
 *   (gross) and without VAT (net = gross − VAT), shipping and fees included.
 * - Cancelled orders are left out of every sales figure; unpaid orders that
 *   are not cancelled count, because the sale was made.
 * - Days are calendar days in the shop's timezone (App::$appTimezone).
 *   orders.placed_at holds local time of that timezone (Time::now() when
 *   placed), so the day boundaries are computed here in PHP and passed as
 *   bindings; the database clock and its session timezone are never used.
 */
class DashboardStats implements DashboardStatsProviderInterface
{
    public const string PERIOD_TODAY   = 'today';
    public const string PERIOD_LAST_7  = 'last7';
    public const string PERIOD_LAST_30 = 'last30';

    /**
     * Period => number of calendar days, today included.
     */
    public const array PERIODS = [
        self::PERIOD_TODAY   => 1,
        self::PERIOD_LAST_7  => 7,
        self::PERIOD_LAST_30 => 30,
    ];

    private readonly SalesStats $config;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    private readonly Time $now;

    public function __construct(?SalesStats $config = null, ?Time $now = null)
    {
        $this->config = $config ?? config(SalesStats::class);
        $this->db     = db_connect();
        $this->now    = ($now ?? Time::now())->setTimezone(config(App::class)->appTimezone);
    }

    /**
     * Start of the day $daysBack days before today, as stored in placed_at.
     */
    public function dayStart(int $daysBack = 0): Time
    {
        return $this->now->subDays($daysBack)->setTime(0, 0, 0);
    }

    /**
     * Start of tomorrow: the exclusive end of every period.
     */
    public function periodEnd(): Time
    {
        return $this->dayStart()->addDays(1);
    }

    #[Override]
    public function day(): string
    {
        return $this->dayStart()->format('Ymd');
    }

    /**
     * The aggregate figures of the dashboard.
     *
     * @return array{kpis: array<string, array{orders: int, gross: int, net: int, average: int}>, unpaid: array{orders: int, gross: int}, toShip: int, revenueByDay: array<string, array{gross: int, orders: int}>, topProducts: list<array{sku: string, name: string, variant: string|null, quantity: int, gross: int}>}
     */
    #[Override]
    public function sales(): array
    {
        return [
            'kpis'         => $this->kpis(),
            'unpaid'       => $this->unpaidBankTransfers(),
            'toShip'       => $this->ordersToShip(),
            'revenueByDay' => $this->revenueByDay(),
            'topProducts'  => $this->topProducts(),
        ];
    }

    /**
     * Orders, revenue (gross and net) and average order value per period.
     *
     * @return array<string, array{orders: int, gross: int, net: int, average: int}>
     */
    public function kpis(): array
    {
        $kpis = [];

        foreach (self::PERIODS as $period => $days) {
            $row = $this->salesIn($this->dayStart($days - 1))
                ->select('COUNT(*) AS order_count, COALESCE(SUM(total_gross), 0) AS gross, COALESCE(SUM(total_vat), 0) AS vat', false)
                ->get()
                ->getRowArray() ?? [];

            $orders = (int) ($row['order_count'] ?? 0);
            $gross  = (int) ($row['gross'] ?? 0);

            $kpis[$period] = [
                'orders'  => $orders,
                'gross'   => $gross,
                'net'     => $gross - (int) ($row['vat'] ?? 0),
                'average' => self::average($gross, $orders),
            ];
        }

        return $kpis;
    }

    /**
     * Orders paid by bank transfer that still wait for the money (not
     * cancelled), with the amount outstanding: the "unpaid" quick filter
     * of the order list (OrderModel::unpaidTransfers()).
     *
     * @return array{orders: int, gross: int}
     */
    public function unpaidBankTransfers(): array
    {
        $row = OrderModel::unpaidTransfers($this->db->table('orders'), $this->config->bankTransferMethods)
            ->select('COUNT(*) AS order_count, COALESCE(SUM(total_gross), 0) AS gross', false)
            ->get()
            ->getRowArray() ?? [];

        return ['orders' => (int) ($row['order_count'] ?? 0), 'gross' => (int) ($row['gross'] ?? 0)];
    }

    /**
     * Orders that can go out: the "toShip" quick filter of the order list
     * (OrderModel::toShip()).
     */
    public function ordersToShip(): int
    {
        return OrderModel::toShip($this->db->table('orders'), (new PaymentService())->prepaymentCodes())->countAllResults();
    }

    /**
     * Gross revenue and order count per day for the chart, oldest first,
     * with every day present (zero when nothing was sold).
     *
     * @return array<string, array{gross: int, orders: int}> Y-m-d => figures
     */
    public function revenueByDay(): array
    {
        $days  = max(1, $this->config->chartDays);
        $start = $this->dayStart($days - 1);
        $rows  = $this->salesIn($start)
            ->select('DATE(placed_at) AS day, COUNT(*) AS order_count, COALESCE(SUM(total_gross), 0) AS gross', false)
            ->groupBy('DATE(placed_at)', false)
            ->get()
            ->getResultArray();

        $byDay = [];

        for ($i = 0; $i < $days; $i++) {
            $byDay[$start->addDays($i)->format('Y-m-d')] = ['gross' => 0, 'orders' => 0];
        }

        foreach ($rows as $row) {
            $day = (string) $row['day'];

            if (isset($byDay[$day])) {
                $byDay[$day] = ['gross' => (int) $row['gross'], 'orders' => (int) $row['order_count']];
            }
        }

        return $byDay;
    }

    /**
     * Best-selling variants of the last 30 days by quantity, then revenue.
     * Revenue is the sum of the line totals incl. VAT. Lines are grouped by
     * SKU, so a variant deleted since still counts.
     *
     * @return list<array{sku: string, name: string, variant: string|null, quantity: int, gross: int}>
     */
    public function topProducts(): array
    {
        // Aliases, so the raw SQL works with a table prefix as well.
        $rows = $this->db->table('order_items AS oi')
            ->select('oi.sku, MAX(oi.name) AS name, MAX(oi.variant_label) AS variant_label', false)
            ->select('SUM(oi.quantity) AS quantity, SUM(oi.line_total_gross) AS gross', false)
            ->join('orders AS o', 'o.id = oi.order_id')
            ->where('o.placed_at >=', $this->dayStart(self::PERIODS[self::PERIOD_LAST_30] - 1)->toDateTimeString())
            ->where('o.placed_at <', $this->periodEnd()->toDateTimeString())
            ->where('o.status !=', Status::Cancelled->value)
            ->groupBy('oi.sku')
            ->orderBy('quantity', 'DESC')
            ->orderBy('gross', 'DESC')
            ->orderBy('oi.sku', 'ASC')
            ->limit($this->config->topProductsLimit)
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'sku'      => (string) $row['sku'],
            'name'     => (string) $row['name'],
            'variant'  => $row['variant_label'] === null ? null : (string) $row['variant_label'],
            'quantity' => (int) $row['quantity'],
            'gross'    => (int) $row['gross'],
        ], $rows);
    }

    /**
     * The low-stock threshold of the seller's low-stock e-mail
     * (Orders::$lowStockThreshold), so the dashboard and the e-mail agree.
     */
    #[Override]
    public function lowStockThreshold(): int
    {
        return config(OrdersConfig::class)->lowStockThreshold;
    }

    /**
     * Tracked variants of live products with few pieces left (backorders
     * below zero included), fewest first.
     *
     * @return list<array{product_id: int, variant_id: int, sku: string, name: string, stock: int}>
     */
    #[Override]
    public function lowStock(string $locale): array
    {
        $defaultLocale = config(App::class)->defaultLocale;
        $rows          = $this->db->table('product_variants AS v')
            ->select('v.id, v.product_id, v.sku, v.stock_on_hand')
            ->select('COALESCE(current_name.name, default_name.name, v.sku) AS name', false)
            ->join('products AS p', 'p.id = v.product_id')
            ->join('product_translations AS current_name', 'current_name.product_id = p.id AND current_name.locale = ' . $this->db->escape($locale), 'left')
            ->join('product_translations AS default_name', 'default_name.product_id = p.id AND default_name.locale = ' . $this->db->escape($defaultLocale), 'left')
            ->where('v.deleted_at')
            ->where('p.deleted_at')
            ->where('v.track_stock', 1)
            // Made to order does not sell from stock
            ->where('v.availability', 'in_stock')
            ->where('v.stock_on_hand <=', $this->lowStockThreshold())
            ->orderBy('v.stock_on_hand', 'ASC')
            ->orderBy('v.sku', 'ASC')
            ->limit($this->config->lowStockLimit)
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'product_id' => (int) $row['product_id'],
            'variant_id' => (int) $row['id'],
            'sku'        => (string) $row['sku'],
            'name'       => (string) $row['name'],
            'stock'      => (int) $row['stock_on_hand'],
        ], $rows);
    }

    /**
     * The newest orders as the dashboard lists them.
     *
     * @return list<DashboardOrder>
     */
    #[Override]
    public function latestOrders(): array
    {
        /** @var list<Order> $orders */
        $orders = model(OrderModel::class, false)
            ->orderBy('placed_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll($this->config->latestOrdersLimit);

        return array_map(static fn (Order $order): DashboardOrder => new DashboardOrder(
            id: $order->id,
            number: $order->number,
            placedAt: $order->placed_at,
            customerName: (string) ($order->billing_address['name'] ?? ''),
            email: $order->email,
            statusLabel: $order->status()->label(),
            paymentStatusLabel: $order->paymentStatus()->label(),
            statusBadge: $order->status()->badge(),
            paymentStatusBadge: $order->paymentStatus()->badge(),
            totalGross: $order->total_gross,
        ), $orders);
    }

    /**
     * Average in whole cents, rounded half up; 0 without orders.
     */
    public static function average(int $total, int $count): int
    {
        if ($count <= 0) {
            return 0;
        }

        return intdiv(2 * $total + $count, 2 * $count);
    }

    /**
     * Non-cancelled orders placed from $from up to the end of today.
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function salesIn(Time $from): BaseBuilder
    {
        return $this->db->table('orders')
            ->where('placed_at >=', $from->toDateTimeString())
            ->where('placed_at <', $this->periodEnd()->toDateTimeString())
            ->where('status !=', Status::Cancelled->value);
    }
}
