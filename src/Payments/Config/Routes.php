<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Admin. session and permission:admin.access already guard admin* (app
 * Registrar); payment methods are shop settings, so these routes also
 * need admin.settings (superadmin only, like the seller details).
 *
 * @var RouteCollection $routes
 */
$routes->group('admin/payment-methods', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Payments\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'PaymentMethodController::index', ['as' => 'admin-payment-methods']);
    $routes->get('new', 'PaymentMethodController::new', ['as' => 'admin-payment-method-new']);
    $routes->post('/', 'PaymentMethodController::create', ['as' => 'admin-payment-method-create']);
    $routes->get('(:num)', 'PaymentMethodController::edit/$1', ['as' => 'admin-payment-method-edit']);
    $routes->post('(:num)', 'PaymentMethodController::update/$1', ['as' => 'admin-payment-method-update']);
});
