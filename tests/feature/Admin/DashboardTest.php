<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\Mock\MockCache;
use IgniterShop\Admin\Config\Dashboard;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use Tests\Support\Admin\DashboardFixtures;

/**
 * The admin dashboard: figures by permission, CSP-safe chart, caching.
 *
 * @internal
 */
final class DashboardTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use DashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Services::injectMock('cache', new MockCache());
        Time::setTestNow('2026-11-19 12:00:00', 'Europe/Bratislava');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        Services::resetSingle('cache');

        parent::tearDown();
    }

    public function testAdminSeesKpisChartTopProductsLowStockAndLatestOrders(): void
    {
        $this->seedShop();
        $this->makeVariant('LOW-1', 1000, ['track_stock' => 1, 'stock_on_hand' => 1]);
        $this->orderAt('2026-11-19 09:00:00', 12_345, ['total_vat' => 2308], [['sku' => 'MUG-1', 'quantity' => 3, 'gross' => 12_345]]);
        $this->orderAt('2026-11-19 10:00:00', 50_000, ['status' => 'cancelled']);

        $result = $this->actingAs($this->admin())->get('admin');

        $result->assertOK();
        $result->assertSee('data-revenue-chart');
        $result->assertSee(format_money(12345));
        $result->assertSee(format_money(10037)); // net
        $result->assertSee('MUG-1');
        $result->assertSee('LOW-1');
        $result->assertSee('data-latest-orders');
        $result->assertSee('admin/orders?quick=unpaid');
        $result->assertSee('admin/orders?quick=toShip');
        $result->assertSee(lang('Admin.dashboard.rules', [config('App')->appTimezone]));
        // 123,45 € + the cancelled 500 € would be 623,45 €.
        $result->assertDontSee(format_money(62345));
    }

    public function testWithoutSalesTheChartGivesWayToANoSalesMessage(): void
    {
        $this->seedShop();

        $this->assertNoChart();
    }

    public function testOnlyACancelledOrderLeavesTheChartEmpty(): void
    {
        $this->orderAt('2026-11-18 09:00:00', 5000, ['status' => 'cancelled']);

        $this->assertNoChart();
    }

    public function testOnlyAnOrderOlderThanTheChartWindowLeavesTheChartEmpty(): void
    {
        $this->orderAt('2026-09-01 09:00:00', 5000);

        $this->assertNoChart();
    }

    public function testASmallSaleInTheWindowShowsTheChart(): void
    {
        $this->orderAt('2026-11-18 09:00:00', 100);

        $result = $this->actingAs($this->admin())->get('admin');

        $result->assertOK();
        $result->assertSee('data-revenue-chart');
        $result->assertDontSee('data-revenue-empty');
    }

    public function testChartIsCspSafe(): void
    {
        $this->orderAt('2026-11-18 09:00:00', 1000);

        $body = (string) $this->actingAs($this->admin())->get('admin')->response()->getBody();
        $svg  = substr($body, (int) strpos($body, '<svg'), (int) strpos($body, '</svg>') - (int) strpos($body, '<svg'));

        // The dashboard's own markup; the layout (and the testing toolbar,
        // which carries a nonce) is not part of this view.
        $start = (int) strpos($body, 'class="page-body"');
        $main  = substr($body, $start, (int) strpos($body, 'data-rules', $start) - $start);

        $this->assertStringContainsString('<path d="M', $svg);
        $this->assertStringNotContainsString('style=', $body);
        $this->assertStringNotContainsString('<style', $main);
        $this->assertStringNotContainsString('<script', $main);
        $this->assertSame(0, preg_match('/\son[a-z]+=/i', $main), 'no inline event handler');
    }

    public function testStaffWithoutOrderOrCatalogPermissionSeesNoFigures(): void
    {
        $this->orderAt('2026-11-19 09:00:00', 12_345);
        $staff = $this->makeUser();
        $staff->addPermission('admin.access');

        $result = $this->actingAs($staff)->get('admin');

        $result->assertOK();
        $result->assertSee(lang('Admin.dashboard.welcome'));
        $result->assertDontSee('data-kpis');
        $result->assertDontSee('data-low-stock');
        $result->assertDontSee(format_money(12345));
    }

    public function testWithoutAStatsProviderTheAdminSeesOnlyTheWelcome(): void
    {
        $this->orderAt('2026-11-19 09:00:00', 12_345);
        $config   = config(Dashboard::class);
        $previous = $config->statsProvider;

        $config->statsProvider = null;

        try {
            $result = $this->actingAs($this->admin())->get('admin');
        } finally {
            $config->statsProvider = $previous;
        }

        $result->assertOK();
        $result->assertSee(lang('Admin.dashboard.welcome'));
        $result->assertDontSee('data-kpis');
        $result->assertDontSee('data-low-stock');
        $result->assertDontSee(format_money(12345));
    }

    public function testSalesFiguresAreCachedBriefly(): void
    {
        $this->orderAt('2026-11-19 09:00:00', 1000);
        $admin = $this->admin();

        $this->actingAs($admin)->get('admin')->assertSee(format_money(1000));
        $this->orderAt('2026-11-19 10:00:00', 2000);

        // Same figures until the cache expires; the latest orders are live.
        $cached = $this->actingAs($admin)->get('admin');
        $cached->assertDontSee(format_money(3000));
        $cached->assertSee(format_money(2000));

        cache()->clean();
        $this->actingAs($admin)->get('admin')->assertSee(format_money(3000));
    }

    private function assertNoChart(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');

        $result->assertOK();
        $result->assertSee('data-revenue-empty');
        $result->assertDontSee('data-revenue-chart');
    }
}
