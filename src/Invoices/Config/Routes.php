<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// The customer's PDF download, under the order page and guarded the same
// way: a signed URL or the signed-in owner (InvoiceLinks).
$routes->get('orders/([0-9A-HJKMNP-TV-Z]{26})/invoices/([A-Z0-9]{1,20})', '\IgniterShop\Invoices\Controllers\InvoiceController::download/$1/$2', ['as' => 'order-invoice']);

// Admin. session and permission:admin.access already guard admin* (app
// Registrar); invoices belong to orders, so they need orders.manage.
$routes->group('admin/invoices', ['filter' => 'permission:orders.manage', 'namespace' => 'IgniterShop\Invoices\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'InvoiceController::index', ['as' => 'admin-invoices']);
    $routes->get('(:num)', 'InvoiceController::show/$1', ['as' => 'admin-invoice-show']);
    $routes->get('(:num)/pdf', 'InvoiceController::pdf/$1', ['as' => 'admin-invoice-pdf']);
    $routes->get('(:num)/xml', 'InvoiceController::xml/$1', ['as' => 'admin-invoice-xml']);
    $routes->post('(:num)/credit-note', 'InvoiceController::creditNote/$1', ['as' => 'admin-invoice-credit-note']);
    $routes->post('order/(:num)', 'InvoiceController::issue/$1', ['as' => 'admin-invoice-issue']);
});
