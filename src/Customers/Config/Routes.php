<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Customers admin. session and permission:admin.access already guard admin*
 * (app Registrar); these routes also need customers.manage. The GDPR export
 * and erasure of a customer are routes of the Account domain, under the
 * same admin/customers paths.
 *
 * @var RouteCollection $routes
 */
$routes->group('admin/customers', ['filter' => 'permission:customers.manage', 'namespace' => 'IgniterShop\Customers\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'CustomerController::index', ['as' => 'admin-customers']);
    $routes->get('(:num)', 'CustomerController::show/$1', ['as' => 'admin-customer-show']);
    $routes->get('(:num)/edit', 'CustomerController::edit/$1', ['as' => 'admin-customer-edit']);
    $routes->post('(:num)', 'CustomerController::update/$1', ['as' => 'admin-customer-update']);
});
