<?php

declare(strict_types=1);

namespace Tests\Unit\Admin;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Admin\Config\AdminSearch;
use IgniterShop\Admin\Services\AdminSearchService;
use Tests\Support\Admin\FailingSearch;
use Tests\Support\Admin\FakeOrderSearch;
use Tests\Support\Admin\FakeProductSearch;

/**
 * @internal
 */
final class AdminSearchServiceTest extends CIUnitTestCase
{
    public function testRunsOnlyTheProvidersTheUserMayUse(): void
    {
        $service = $this->service([FakeOrderSearch::class, FakeProductSearch::class]);

        $groups = $service->search('ab', static fn (string $permission): bool => $permission === 'catalog.manage');

        $this->assertSame(['Products'], array_keys($groups));
        $this->assertSame('Product ab', $groups['Products'][0]->title);
    }

    public function testGroupsKeepTheOrderOfTheProvidersAndAreCapped(): void
    {
        $service = $this->service([FakeOrderSearch::class, FakeProductSearch::class]);

        $groups = $service->search('ab', static fn (): bool => true);

        $this->assertSame(['Orders', 'Products'], array_keys($groups));
        $this->assertCount(3, $groups['Orders']);
        $this->assertCount(7, $service->search('ab', static fn (): bool => true, 7)['Orders']);
    }

    public function testAFailingProviderIsLoggedAndTheOthersStillAnswer(): void
    {
        $service = $this->service([FailingSearch::class, FakeProductSearch::class, 'Tests\Support\Admin\Missing']);

        $groups = $service->search('ab', static fn (): bool => true);

        $this->assertSame(['Products'], array_keys($groups));
        $this->assertLogContains('error', 'Search backend is down');
        $this->assertLogContains('error', 'Tests\Support\Admin\Missing does not exist');
    }

    public function testAFailingProviderTheUserMayNotUseIsNotRun(): void
    {
        FailingSearch::$calls = 0;
        $service              = $this->service([FailingSearch::class]);

        $this->assertSame([], $service->search('ab', static fn (): bool => false));
        $this->assertSame(0, FailingSearch::$calls);
    }

    public function testShortQueriesAreNotSearched(): void
    {
        $service = $this->service([FakeOrderSearch::class]);

        $this->assertSame([], $service->search(' a ', static fn (): bool => true));
        $this->assertFalse($service->isSearchable('a'));
        $this->assertTrue($service->isSearchable('ab'));
    }

    public function testQueryIsTrimmedCollapsedAndCut(): void
    {
        $config            = new AdminSearch();
        $config->maxLength = 5;
        $service           = new AdminSearchService($config);

        $this->assertSame('a b', $service->normalise("  a \t\n b  "));
        $this->assertSame('ľščťž', $service->normalise('ľščťžý'));
    }

    public function testQuickActionsNeedThePermissionAndARoute(): void
    {
        $config          = new AdminSearch();
        $config->actions = [
            ['label' => 'Catalog.admin.products.new', 'route' => 'admin-catalog-product-new', 'icon' => 'plus', 'permission' => 'catalog.manage'],
            ['label' => 'Discounts.admin.new', 'route' => 'admin-discount-new', 'icon' => 'plus', 'permission' => 'discounts.manage'],
            ['label' => 'Admin.search.title', 'route' => 'no-such-route', 'icon' => 'search'],
        ];
        $service = new AdminSearchService($config);
        $menu    = [['title' => null, 'items' => [['label' => 'Dashboard', 'url' => '/admin', 'icon' => 'layout-dashboard', 'active' => true]]]];

        $actions = $service->quickActions($menu, static fn (string $permission): bool => $permission === 'catalog.manage');

        $this->assertSame(['Dashboard', lang('Catalog.admin.products.new')], array_column($actions, 'label'));
        $this->assertStringEndsWith('admin/catalog/products/new', $actions[1]['url']);
        $this->assertSame(lang('Admin.search.actions'), $actions[1]['section']);
    }

    /**
     * @param list<string> $providers
     */
    private function service(array $providers): AdminSearchService
    {
        $config            = new AdminSearch();
        $config->providers = $providers;
        $config->perGroup  = 3;

        return new AdminSearchService($config);
    }
}
