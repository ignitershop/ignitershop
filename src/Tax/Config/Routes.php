<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Admin. session and permission:admin.access already guard admin* (the
 * platform Registrar); tax rates are shop settings, so these routes also
 * need admin.settings, like the shipping and payment methods.
 *
 * A class is addressed by its code. `new` comes first and is not allowed
 * as a code.
 *
 * @var RouteCollection $routes
 */
$routes->group('admin/tax-classes', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Tax\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'TaxClassController::index', ['as' => 'admin-tax-classes']);
    $routes->get('new', 'TaxClassController::new', ['as' => 'admin-tax-class-new']);
    $routes->post('/', 'TaxClassController::create', ['as' => 'admin-tax-class-create']);
    $routes->get('(:segment)', 'TaxClassController::show/$1', ['as' => 'admin-tax-class']);
    $routes->post('(:segment)', 'TaxClassController::update/$1', ['as' => 'admin-tax-class-update']);
    $routes->post('(:segment)/delete', 'TaxClassController::delete/$1', ['as' => 'admin-tax-class-delete']);
    $routes->post('(:segment)/rates', 'TaxClassController::changeRate/$1', ['as' => 'admin-tax-class-rate-new']);
    $routes->post('(:segment)/rates/(:num)', 'TaxClassController::correctRate/$1/$2', ['as' => 'admin-tax-class-rate']);
    $routes->post('(:segment)/rates/(:num)/delete', 'TaxClassController::removeRate/$1/$2', ['as' => 'admin-tax-class-rate-delete']);
});
