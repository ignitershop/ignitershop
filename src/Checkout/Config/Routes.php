<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/** @var RouteCollection $routes */
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->get('checkout', '\IgniterShop\Checkout\Controllers\CheckoutController::index', ['as' => $as . 'checkout']);
    $routes->post('checkout', '\IgniterShop\Checkout\Controllers\CheckoutController::place', ['as' => $as . 'checkout-place', 'filter' => 'checkout-throttle']);
    $routes->post('checkout/methods', '\IgniterShop\Checkout\Controllers\CheckoutController::methods', ['as' => $as . 'checkout-methods', 'filter' => 'checkout-throttle:updates']);
    // The pickup point picked in the carrier's picker, stored on the visitor's
    // own cart only.
    $routes->post('checkout/pickup-point', '\IgniterShop\Checkout\Controllers\CheckoutController::pickupPoint', ['as' => $as . 'checkout-pickup-point', 'filter' => 'checkout-throttle:updates']);
    // E-mail and marketing consent typed at checkout, kept on the visitor's own
    // cart for the cart reminder (only while cart reminders are on).
    $routes->post('checkout/contact', '\IgniterShop\Checkout\Controllers\CheckoutController::contact', ['as' => $as . 'checkout-contact', 'filter' => 'checkout-throttle:updates']);
    $routes->post('checkout/coupon', '\IgniterShop\Checkout\Controllers\CheckoutController::coupon', ['as' => $as . 'checkout-coupon']);
    $routes->post('checkout/coupon/remove', '\IgniterShop\Checkout\Controllers\CheckoutController::removeCoupon', ['as' => $as . 'checkout-coupon-remove']);
});
