<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/** @var RouteCollection $routes */

// Item ids in these URLs are always looked up inside the visitor's own
// cart (CartService), never on their own.
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->group('cart', static function (RouteCollection $routes) use ($as): void {
        $routes->get('/', '\IgniterShop\Cart\Controllers\CartController::index', ['as' => $as . 'cart']);
        $routes->get('count', '\IgniterShop\Cart\Controllers\CartController::count', ['as' => $as . 'cart-count']);
        $routes->post('items', '\IgniterShop\Cart\Controllers\CartController::add', ['as' => $as . 'cart-add']);
        $routes->post('items/(:num)', '\IgniterShop\Cart\Controllers\CartController::update/$1', ['as' => $as . 'cart-update']);
        $routes->post('items/(:num)/remove', '\IgniterShop\Cart\Controllers\CartController::remove/$1', ['as' => $as . 'cart-remove']);
        $routes->post('clear', '\IgniterShop\Cart\Controllers\CartController::clear', ['as' => $as . 'cart-clear']);
        $routes->post('shipping', '\IgniterShop\Cart\Controllers\CartController::shipping', ['as' => $as . 'cart-shipping']);
        $routes->post('payment', '\IgniterShop\Cart\Controllers\CartController::payment', ['as' => $as . 'cart-payment']);
        $routes->post('coupon', '\IgniterShop\Cart\Controllers\CartController::coupon', ['as' => $as . 'cart-coupon']);
        $routes->post('coupon/remove', '\IgniterShop\Cart\Controllers\CartController::removeCoupon', ['as' => $as . 'cart-coupon-remove']);
    });
});

$routes->group('cart', static function (RouteCollection $routes): void {
    // Links of the cart reminder e-mail, signed (CartReminderLinks). The
    // unsubscribe POST has a CSRF exception (app Registrar) for one-click
    // unsubscribe from mail clients.
    $routes->get('restore/([0-9A-HJKMNP-TV-Z]{26})', '\IgniterShop\Cart\Controllers\CartReminderController::restore/$1', ['as' => 'cart-restore']);
    $routes->get('unsubscribe/([0-9a-f]{64})', '\IgniterShop\Cart\Controllers\CartReminderController::unsubscribe/$1', ['as' => 'cart-unsubscribe']);
    $routes->post('unsubscribe/([0-9a-f]{64})', '\IgniterShop\Cart\Controllers\CartReminderController::confirmUnsubscribe/$1', ['as' => 'cart-unsubscribe-confirm']);
});

/*
 * Marketing › Cart reminders. session and permission:admin.access already
 * guard admin* (app Registrar); these routes also need admin.settings.
 */
$routes->group('admin/cart-reminders', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Cart\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'CartReminderSettingsController::edit', ['as' => 'admin-cart-reminders']);
    $routes->post('/', 'CartReminderSettingsController::update', ['as' => 'admin-cart-reminders-update']);
});
