<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\I18n\Time;
use IgniterShop\Admin\Config\Dashboard;
use IgniterShop\Admin\Data\DashboardOrder;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Services\DashboardStats;
use IgniterShop\Payments\Database\Seeds\PaymentMethodSeeder;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use Tests\Support\Admin\DashboardFixtures;

/**
 * @internal
 */
final class DashboardStatsTest extends DatabaseTestCase
{
    use CartFixtures;
    use DashboardFixtures;

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testKpisUseSpringfieldDayBoundariesAndSkipCancelledOrders(): void
    {
        // 23:30 UTC on 28 March 2026 is already 00:30 on the 29th in
        // Springfield (CET, UTC+1), the day the clocks go forward.
        $stats = new DashboardStats(null, Time::parse('2026-03-28 23:30:00', 'UTC'));

        $this->orderAt('2026-03-29 00:00:00', 1000, ['total_vat' => 187]);                  // today
        $this->orderAt('2026-03-28 23:59:59', 2000, ['total_vat' => 374]);                  // yesterday
        $this->orderAt('2026-03-23 00:00:00', 500);                                           // 6 days back
        $this->orderAt('2026-03-22 23:59:59', 700);                                           // 7 days back
        $this->orderAt('2026-02-28 00:00:00', 300);                                           // 29 days back
        $this->orderAt('2026-02-27 23:59:59', 9000);                                          // 30 days back
        $this->orderAt('2026-03-29 00:10:00', 99_999, ['status' => 'cancelled']);             // cancelled
        $this->orderAt('2026-03-30 00:00:00', 88_888);                                        // tomorrow

        $kpis = $stats->kpis();

        $this->assertSame(['orders' => 1, 'gross' => 1000, 'net' => 813, 'average' => 1000], $kpis['today']);
        // 3500 / 3 = 1166.67, rounded half up in whole cents.
        $this->assertSame(['orders' => 3, 'gross' => 3500, 'net' => 2939, 'average' => 1167], $kpis['last7']);
        $this->assertSame(['orders' => 5, 'gross' => 4500, 'net' => 3939, 'average' => 900], $kpis['last30']);
    }

    public function testRevenueByDayHasEveryDayOfTheLast30(): void
    {
        $stats = new DashboardStats(null, Time::parse('2026-11-19 12:00:00', 'Europe/Bratislava'));

        $this->orderAt('2026-11-19 08:00:00', 1000);
        $this->orderAt('2026-11-19 23:59:59', 250);
        $this->orderAt('2026-11-18 00:00:00', 2000);
        $this->orderAt('2026-11-18 10:00:00', 5000, ['status' => 'cancelled']);
        $this->orderAt('2026-10-21 00:00:00', 700);
        $this->orderAt('2026-10-20 23:59:59', 9999);

        $days = $stats->revenueByDay();

        $this->assertCount(30, $days);
        $this->assertSame('2026-10-21', array_key_first($days));
        $this->assertSame('2026-11-19', array_key_last($days));
        $this->assertSame(['gross' => 1250, 'orders' => 2], $days['2026-11-19']);
        $this->assertSame(['gross' => 2000, 'orders' => 1], $days['2026-11-18']);
        $this->assertSame(['gross' => 700, 'orders' => 1], $days['2026-10-21']);
        $this->assertSame(['gross' => 0, 'orders' => 0], $days['2026-11-01']);
    }

    public function testTopProductsByQuantityThenRevenueWithoutCancelledOrders(): void
    {
        $stats = new DashboardStats(null, Time::parse('2026-11-19 12:00:00', 'Europe/Bratislava'));

        $this->orderAt('2026-11-19 08:00:00', 1500, [], [['sku' => 'MUG', 'quantity' => 2, 'gross' => 1000], ['sku' => 'CAP', 'quantity' => 1, 'gross' => 500]]);
        $this->orderAt('2026-11-10 08:00:00', 2500, [], [['sku' => 'MUG', 'quantity' => 1, 'gross' => 500], ['sku' => 'BAG', 'quantity' => 1, 'gross' => 2000]]);
        $this->orderAt('2026-11-11 08:00:00', 5000, ['status' => 'cancelled'], [['sku' => 'CAP', 'quantity' => 50, 'gross' => 5000]]);
        $this->orderAt('2026-10-01 08:00:00', 5000, [], [['sku' => 'OLD', 'quantity' => 99, 'gross' => 5000]]);

        $top = $stats->topProducts();

        $this->assertSame(['MUG', 'BAG', 'CAP'], array_column($top, 'sku'));
        $this->assertSame(3, $top[0]['quantity']);
        $this->assertSame(1500, $top[0]['gross']);
        $this->assertSame(2000, $top[1]['gross']);
        $this->assertSame('Product BAG', $top[1]['name']);
    }

    public function testUnpaidBankTransfersAndOrdersToShip(): void
    {
        // To ship leaves out prepaid methods, which the payment methods say
        $this->seed(PaymentMethodSeeder::class);
        $stats = new DashboardStats();

        $this->orderAt('2026-01-01 08:00:00', 1000);                                                            // bank, pending: unpaid, not to ship
        $this->orderAt('2026-01-02 08:00:00', 2000, ['payment_status' => 'paid']);                              // paid: to ship
        $this->orderAt('2026-01-03 08:00:00', 3000, ['status' => 'cancelled']);                                 // cancelled: neither
        $this->orderAt('2026-01-04 08:00:00', 4000, ['payment_method_code' => 'cash_on_delivery', 'status' => 'processing']); // COD: to ship
        $this->orderAt('2026-01-05 08:00:00', 5000, ['status' => 'shipped']);                                   // shipped, unpaid: unpaid only

        $this->assertSame(['orders' => 2, 'gross' => 6000], $stats->unpaidBankTransfers());
        $this->assertSame(2, $stats->ordersToShip());
    }

    public function testLowStockListsTrackedLiveVariantsFewestFirst(): void
    {
        $this->seedShop();
        $this->makeVariant('LOW-2', 1000, ['track_stock' => 1, 'stock_on_hand' => 2]);
        $this->makeVariant('LOW-0', 1000, ['track_stock' => 1, 'stock_on_hand' => -1, 'allow_backorder' => 1]);
        $this->makeVariant('LOW-3', 1000, ['track_stock' => 1, 'stock_on_hand' => 3]);
        $this->makeVariant('PLENTY', 1000, ['track_stock' => 1, 'stock_on_hand' => 50]);
        $this->makeVariant('UNTRACKED', 1000, ['track_stock' => 0, 'stock_on_hand' => 0]);

        $low = (new DashboardStats())->lowStock(Locales::second());

        $this->assertSame(['LOW-0', 'LOW-2'], array_column($low, 'sku'));
        $this->assertSame(-1, $low[0]['stock']);
        $this->assertSame('Product LOW-0', $low[0]['name']);

        // The same threshold as the seller's low-stock e-mail.
        $config                    = config(OrdersConfig::class);
        $previous                  = $config->lowStockThreshold;
        $config->lowStockThreshold = 3;

        try {
            $this->assertSame(3, (new DashboardStats())->lowStockThreshold());
            $this->assertSame(['LOW-0', 'LOW-2', 'LOW-3'], array_column((new DashboardStats())->lowStock(Locales::second()), 'sku'));
        } finally {
            $config->lowStockThreshold = $previous;
        }
    }

    public function testItIsTheDashboardsRegisteredStatsProvider(): void
    {
        $this->assertSame(DashboardStats::class, config(Dashboard::class)->statsProvider);

        $stats = new DashboardStats(null, Time::parse('2026-11-19 23:30:00', 'UTC'));

        // 00:30 on the 20th in Springfield
        $this->assertSame('20261120', $stats->day());

        $this->orderAt('2026-11-20 00:10:00', 1000);
        $sales = $stats->sales();

        $this->assertSame(['kpis', 'unpaid', 'toShip', 'revenueByDay', 'topProducts'], array_keys($sales));
        $this->assertSame(1000, $sales['kpis']['today']['gross']);
        $this->assertSame(['orders' => 1, 'gross' => 1000], $sales['unpaid']);
    }

    public function testLatestOrdersArePlainValuesNewestFirst(): void
    {
        $older = $this->orderAt('2026-11-18 08:00:00', 1000);
        $newer = $this->orderAt('2026-11-19 08:00:00', 2500, ['payment_status' => 'paid']);

        $orders = (new DashboardStats())->latestOrders();

        $this->assertContainsOnlyInstancesOf(DashboardOrder::class, $orders);
        $this->assertSame([$newer, $older], array_map(static fn (DashboardOrder $order): int => $order->id, $orders));
        $this->assertSame('Dashboard Test', $orders[0]->customerName);
        $this->assertSame('dashboard@example.com', $orders[0]->email);
        $this->assertSame(2500, $orders[0]->totalGross);
        $this->assertSame(lang('Orders.paymentStatus.paid'), $orders[0]->paymentStatusLabel);
        $this->assertSame('2026-11-19 08:00:00', $orders[0]->placedAt->toDateTimeString());
    }

    public function testAverageRoundsHalfUpInWholeCents(): void
    {
        $this->assertSame(0, DashboardStats::average(1000, 0));
        $this->assertSame(334, DashboardStats::average(1001, 3));  // 333.67
        $this->assertSame(333, DashboardStats::average(1000, 3));  // 333.33
        $this->assertSame(2, DashboardStats::average(3, 2));       // 1.5
    }
}
