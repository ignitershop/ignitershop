<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Admin. session and permission:admin.access already guard admin* (app
 * Registrar); shipping methods are shop settings, so these routes also
 * need admin.settings (superadmin only, like the seller details).
 *
 * @var RouteCollection $routes
 */
$routes->group('admin/shipping-methods', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Shipping\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'ShippingMethodController::index', ['as' => 'admin-shipping-methods']);
    $routes->get('new', 'ShippingMethodController::new', ['as' => 'admin-shipping-method-new']);
    $routes->post('/', 'ShippingMethodController::create', ['as' => 'admin-shipping-method-create']);
    $routes->get('(:num)', 'ShippingMethodController::edit/$1', ['as' => 'admin-shipping-method-edit']);
    $routes->post('(:num)', 'ShippingMethodController::update/$1', ['as' => 'admin-shipping-method-update']);
});
