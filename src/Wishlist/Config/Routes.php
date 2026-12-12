<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/** @var RouteCollection $routes */

// Product ids in these requests are only ever looked up inside the
// visitor's own list (WishlistService).
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->group('wishlist', static function (RouteCollection $routes) use ($as): void {
        $routes->get('/', '\IgniterShop\Wishlist\Controllers\WishlistController::index', ['as' => $as . 'wishlist']);
        $routes->get('count', '\IgniterShop\Wishlist\Controllers\WishlistController::count', ['as' => $as . 'wishlist-count']);
        $routes->post('toggle', '\IgniterShop\Wishlist\Controllers\WishlistController::toggle', ['as' => $as . 'wishlist-toggle']);
    });
});

// The list of a signed-in customer inside the account; the app Registrar
// puts the `session` filter on account*.
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->get('account/wishlist', '\IgniterShop\Wishlist\Controllers\WishlistController::account', ['as' => $as . 'account-wishlist']);
});

$routes->group('wishlist', static function (RouteCollection $routes): void {
    // Withdrawing marketing consent from an offer e-mail, signed. The POST
    // has a CSRF exception (app Registrar) for one-click unsubscribe from
    // mail clients and checks the signature instead.
    $routes->get('unsubscribe/([0-9]+)', '\IgniterShop\Wishlist\Controllers\WishlistController::unsubscribe/$1', ['as' => 'wishlist-unsubscribe']);
    $routes->post('unsubscribe/([0-9]+)', '\IgniterShop\Wishlist\Controllers\WishlistController::confirmUnsubscribe/$1', ['as' => 'wishlist-unsubscribe-confirm']);
});

/*
 * Marketing › Wishlists. session and permission:admin.access already guard
 * admin* (app Registrar); the insights need wishlist.manage, the settings
 * admin.settings. An offer creates a discount code, so it also needs
 * discounts.manage: wishlist.manage alone must not mint coupons. Each
 * group carries its permission, so a route added to it later is guarded
 * too.
 */
$routes->group('admin/wishlist', ['filter' => 'permission:wishlist.manage', 'namespace' => 'IgniterShop\Wishlist\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'WishlistController::index', ['as' => 'admin-wishlist']);
    $routes->get('products/(:num)/offer', 'WishlistController::offer/$1', ['as' => 'admin-wishlist-offer', 'filter' => 'permission:discounts.manage']);
    $routes->post('products/(:num)/offer', 'WishlistController::createOffer/$1', ['as' => 'admin-wishlist-offer-create', 'filter' => 'permission:discounts.manage']);
});
$routes->group('admin/wishlist', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Wishlist\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('settings', 'WishlistSettingsController::edit', ['as' => 'admin-wishlist-settings']);
    $routes->post('settings', 'WishlistSettingsController::update', ['as' => 'admin-wishlist-settings-update']);
});
