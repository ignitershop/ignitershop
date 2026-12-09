<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Admin. session and permission:admin.access already guard admin* (app
// Registrar). Coupon codes are applied through the Cart and Checkout routes.
$routes->group('admin/discounts', ['filter' => 'permission:discounts.manage', 'namespace' => 'IgniterShop\Discounts\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'DiscountController::index', ['as' => 'admin-discounts']);
    $routes->get('new', 'DiscountController::new', ['as' => 'admin-discount-new']);
    $routes->post('/', 'DiscountController::create', ['as' => 'admin-discount-create']);
    $routes->get('(:num)', 'DiscountController::edit/$1', ['as' => 'admin-discount-edit']);
    $routes->post('(:num)', 'DiscountController::update/$1', ['as' => 'admin-discount-update']);
});
