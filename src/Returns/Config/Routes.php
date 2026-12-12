<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/** @var RouteCollection $routes */

// The forms open for the signed-in owner, or after the visitor proved
// access in this session (OrderAccess): through the signed link of the
// order page or the e-mails (orders/{id}/withdrawal, orders/{id}/complaint).
// The order number and e-mail only get that link e-mailed to the order's
// address. Public POSTs are rate limited per IP.
$returnsUlid = '([0-9A-HJKMNP-TV-Z]{26})';

LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as) use ($returnsUlid): void {
    $routes->group('', ['namespace' => 'IgniterShop\Returns\Controllers'], static function (RouteCollection $routes) use ($returnsUlid, $as): void {
        $routes->get('withdrawal', 'WithdrawalController::lookup', ['as' => $as . 'withdrawal']);
        $routes->post('withdrawal', 'WithdrawalController::find', ['as' => $as . 'withdrawal-find', 'filter' => 'returns-throttle']);
        $routes->get('orders/' . $returnsUlid . '/withdrawal', 'WithdrawalController::enter/$1', ['as' => $as . 'order-withdrawal']);
        $routes->get('withdrawal/' . $returnsUlid, 'WithdrawalController::form/$1', ['as' => $as . 'withdrawal-form']);
        $routes->post('withdrawal/' . $returnsUlid, 'WithdrawalController::submit/$1', ['as' => $as . 'withdrawal-submit', 'filter' => 'returns-throttle']);
        $routes->get('withdrawal/sent/' . $returnsUlid, 'WithdrawalController::sent/$1', ['as' => $as . 'withdrawal-sent']);

        $routes->get('complaint', 'ComplaintController::lookup', ['as' => $as . 'complaint']);
        $routes->post('complaint', 'ComplaintController::find', ['as' => $as . 'complaint-find', 'filter' => 'returns-throttle']);
        $routes->get('orders/' . $returnsUlid . '/complaint', 'ComplaintController::enter/$1', ['as' => $as . 'order-complaint']);
        $routes->get('complaint/' . $returnsUlid, 'ComplaintController::form/$1', ['as' => $as . 'complaint-form']);
        $routes->post('complaint/' . $returnsUlid, 'ComplaintController::submit/$1', ['as' => $as . 'complaint-submit', 'filter' => 'returns-throttle']);
        $routes->get('complaint/sent/' . $returnsUlid, 'ComplaintController::sent/$1', ['as' => $as . 'complaint-sent']);
    });
});

// Admin. session and permission:admin.access already guard admin* (app
// Registrar); returns belong to orders, so they need orders.manage.
$routes->group('admin', ['filter' => 'permission:orders.manage', 'namespace' => 'IgniterShop\Returns\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('withdrawals', 'WithdrawalController::index', ['as' => 'admin-withdrawals']);
    $routes->get('withdrawals/(:num)', 'WithdrawalController::show/$1', ['as' => 'admin-withdrawal-show']);
    $routes->post('withdrawals/(:num)/status', 'WithdrawalController::status/$1', ['as' => 'admin-withdrawal-status']);
    $routes->post('withdrawals/(:num)/refund', 'WithdrawalController::refund/$1', ['as' => 'admin-withdrawal-refund']);

    $routes->get('complaints', 'ComplaintController::index', ['as' => 'admin-complaints']);
    $routes->get('complaints/(:num)', 'ComplaintController::show/$1', ['as' => 'admin-complaint-show']);
    $routes->get('complaints/(:num)/photo', 'ComplaintController::photo/$1', ['as' => 'admin-complaint-photo']);
    $routes->get('complaints/(:num)/photos/(:num)', 'ComplaintController::photoFile/$1/$2', ['as' => 'admin-complaint-photo-file']);
    $routes->post('complaints/(:num)/refund', 'ComplaintController::refund/$1', ['as' => 'admin-complaint-refund']);
    $routes->post('complaints/(:num)/status', 'ComplaintController::status/$1', ['as' => 'admin-complaint-status']);
});
