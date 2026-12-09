<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/** @var RouteCollection $routes */

// The customer's order page: a signed URL, or the signed-in owner
// (OrderLinks). The ULID alone opens nothing. An expired link offers a new
// one, e-mailed to the order's address (orders/{id}/link).
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->get('orders/([0-9A-HJKMNP-TV-Z]{26})', '\IgniterShop\Orders\Controllers\OrderController::show/$1', ['as' => $as . 'order-show']);
    $routes->post('orders/([0-9A-HJKMNP-TV-Z]{26})/link', '\IgniterShop\Orders\Controllers\OrderController::requestLink/$1', ['as' => $as . 'order-link-request']);
    $routes->post('orders/([0-9A-HJKMNP-TV-Z]{26})/pay', '\IgniterShop\Orders\Controllers\PaymentController::pay/$1', ['as' => $as . 'order-pay']);
    $routes->get('payments/return/([0-9A-HJKMNP-TV-Z]{26})', '\IgniterShop\Orders\Controllers\PaymentController::returned/$1', ['as' => $as . 'order-payment-return']);
});

// Online payments (PaymentController). The "Pay" form posts to a signed
// URL; the gateway sends the customer back to payments/return and its
// notifications to payments/notify/{method code}, which has a CSRF
// `except` entry in the app Registrar and is verified by the driver.
$routes->post('payments/notify/([a-z0-9_-]{1,64})', '\IgniterShop\Orders\Controllers\PaymentController::notify/$1', ['as' => 'payment-notify']);

// Admin. session and permission:admin.access already guard admin* (app
// Registrar); these routes also need orders.manage, the settings also
// admin.settings (group and route filters add up).
$routes->group('admin/orders', ['filter' => 'permission:orders.manage', 'namespace' => 'IgniterShop\Orders\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'OrderController::index', ['as' => 'admin-orders']);
    $routes->post('bulk-status', 'OrderController::bulkStatus', ['as' => 'admin-orders-bulk-status']);
    $routes->post('bulk-payment', 'OrderController::bulkPayment', ['as' => 'admin-orders-bulk-payment']);
    $routes->get('settings', 'OrderSettingsController::edit', ['as' => 'admin-order-settings', 'filter' => 'permission:admin.settings']);
    $routes->post('settings', 'OrderSettingsController::update', ['as' => 'admin-order-settings-update', 'filter' => 'permission:admin.settings']);
    // Print pages without the admin layout (PrintController), ?order_ids[]=
    $routes->get('print/packing-slips', 'PrintController::packingSlips', ['as' => 'admin-orders-packing-slips']);
    $routes->get('print/pick-list', 'PrintController::pickList', ['as' => 'admin-orders-pick-list']);
    // Shipments of every carrier (ShipmentController); under admin/orders
    // so the Orders menu item stays active.
    $routes->get('shipments', 'ShipmentController::index', ['as' => 'admin-shipments']);
    $routes->post('shipments', 'ShipmentController::bulk', ['as' => 'admin-shipments-bulk']);
    $routes->post('(:num)/shipment', 'ShipmentController::create/$1', ['as' => 'admin-shipment-create']);
    // Downloading the label marks it as printed, so only from the shop's own
    // pages (same-origin), never from a link on another site.
    $routes->get('(:num)/shipment/label', 'ShipmentController::label/$1', ['as' => 'admin-shipment-label', 'filter' => 'same-origin']);
    $routes->post('(:num)/shipment/sync', 'ShipmentController::sync/$1', ['as' => 'admin-shipment-sync']);
    $routes->get('(:num)', 'OrderController::show/$1', ['as' => 'admin-order-show']);
    $routes->post('(:num)/status', 'OrderController::status/$1', ['as' => 'admin-order-status']);
    $routes->post('(:num)/payment', 'OrderController::payment/$1', ['as' => 'admin-order-payment']);
    $routes->post('(:num)/tracking', 'OrderController::tracking/$1', ['as' => 'admin-order-tracking']);
    $routes->post('(:num)/refund', 'OrderController::refund/$1', ['as' => 'admin-order-refund']);
    $routes->post('(:num)/refunds/(:num)/resolve', 'OrderController::resolveRefund/$1/$2', ['as' => 'admin-order-refund-resolve']);
    $routes->post('(:num)/payment-sync', 'OrderController::paymentSync/$1', ['as' => 'admin-order-payment-sync']);
    $routes->post('(:num)/contact', 'OrderController::contact/$1', ['as' => 'admin-order-contact']);
    $routes->post('(:num)/notes', 'NoteController::create/$1', ['as' => 'admin-order-note-create']);
    $routes->post('(:num)/notes/(:num)/delete', 'NoteController::delete/$1/$2', ['as' => 'admin-order-note-delete']);
});
