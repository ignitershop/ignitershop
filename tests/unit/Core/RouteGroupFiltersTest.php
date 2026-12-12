<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Config\Services;
use CodeIgniter\Router\RouteCollection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Modules;
use Config\Routing;

/**
 * How CodeIgniter combines the filters of a route group with those of its
 * routes: merged, the group's first. Admin route groups and the global
 * `url-locale` filter rely on it.
 *
 * @internal
 */
final class RouteGroupFiltersTest extends CIUnitTestCase
{
    public function testARouteKeepsItsGroupsFilterNextToItsOwn(): void
    {
        $routes = $this->routes();
        $routes->group('admin/things', ['filter' => 'permission:things.manage'], static function (RouteCollection $routes): void {
            $routes->get('/', 'Things::index');
            $routes->get('settings', 'Things::settings', ['filter' => 'permission:admin.settings']);
        });

        $this->assertSame(['permission:things.manage'], $routes->getFiltersForRoute('admin/things'));
        $this->assertSame(['permission:things.manage', 'permission:admin.settings'], $routes->getFiltersForRoute('admin/things/settings'));
    }

    public function testNestedGroupsMergeTheirFilters(): void
    {
        $routes = $this->routes();
        $routes->group('outer', ['filter' => 'a'], static function (RouteCollection $routes): void {
            $routes->group('inner', ['filter' => 'b'], static function (RouteCollection $routes): void {
                $routes->get('page', 'Things::page', ['filter' => 'c']);
            });
        });

        $this->assertSame(['a', 'b', 'c'], $routes->getFiltersForRoute('outer/inner/page'));
    }

    private function routes(): RouteCollection
    {
        $routes = new RouteCollection(Services::locator(), new Modules(), new Routing());
        $routes->setHTTPVerb('GET');

        return $routes;
    }
}
