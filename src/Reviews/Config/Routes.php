<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/** @var RouteCollection $routes */
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    // The review page of an order: signed (ReviewLinks) or the signed-in owner.
    $routes->get('review/([0-9A-HJKMNP-TV-Z]{26})', '\IgniterShop\Reviews\Controllers\ReviewController::show/$1', ['as' => $as . 'review-order']);
    // The form posts to the same (signed) URL, the order line in the body
    $routes->post('review/([0-9A-HJKMNP-TV-Z]{26})', '\IgniterShop\Reviews\Controllers\ReviewController::submit/$1', ['as' => $as . 'review-submit', 'filter' => 'review-throttle']);
    // More reviews of a product (htmx "show more")
    $routes->get('reviews/product/(:num)', '\IgniterShop\Reviews\Controllers\ReviewController::more/$1', ['as' => $as . 'reviews-more']);
});
// Withdrawing marketing consent from a review request e-mail, signed
$routes->get('reviews/unsubscribe/([0-9]+)', '\IgniterShop\Reviews\Controllers\ReviewController::unsubscribe/$1', ['as' => 'reviews-unsubscribe']);
$routes->post('reviews/unsubscribe/([0-9]+)', '\IgniterShop\Reviews\Controllers\ReviewController::confirmUnsubscribe/$1', ['as' => 'reviews-unsubscribe-confirm']);

/*
 * Marketing › Reviews. session and permission:admin.access already guard
 * admin* (app Registrar); moderation needs reviews.manage, the settings
 * admin.settings.
 */
$routes->group('admin/reviews', ['namespace' => 'IgniterShop\Reviews\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'ReviewController::index', ['as' => 'admin-reviews', 'filter' => 'permission:reviews.manage']);
    $routes->post('(:num)/approve', 'ReviewController::approve/$1', ['as' => 'admin-review-approve', 'filter' => 'permission:reviews.manage']);
    $routes->post('(:num)/reject', 'ReviewController::reject/$1', ['as' => 'admin-review-reject', 'filter' => 'permission:reviews.manage']);
    $routes->post('(:num)/reply', 'ReviewController::reply/$1', ['as' => 'admin-review-reply', 'filter' => 'permission:reviews.manage']);
    $routes->post('(:num)/delete', 'ReviewController::delete/$1', ['as' => 'admin-review-delete', 'filter' => 'permission:reviews.manage']);
    // A photo of any review, also pending or rejected ones (not public)
    $routes->get('photos/(:num)/(:num)', 'ReviewController::photo/$1/$2', ['as' => 'admin-review-photo', 'filter' => 'permission:reviews.manage']);
    $routes->get('settings', 'ReviewSettingsController::edit', ['as' => 'admin-review-settings', 'filter' => 'permission:admin.settings']);
    $routes->post('settings', 'ReviewSettingsController::update', ['as' => 'admin-review-settings-update', 'filter' => 'permission:admin.settings']);
});
