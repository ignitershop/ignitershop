<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Public feed files for shopping sites. They skip CSRF (app Registrar), so
// a crawler never starts a session.
$routes->get('feeds/([a-z0-9][a-z0-9-]*)\.xml', '\IgniterShop\Feeds\Controllers\FeedController::show/$1', ['as' => 'feed']);

// Admin. session and permission:admin.access already guard admin* (app
// Registrar); feed URLs may carry secret tokens, so settings rights it is.
$routes->group('admin/feeds', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Feeds\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'FeedsController::index', ['as' => 'admin-feeds']);
    $routes->post('([a-z0-9][a-z0-9-]*)/regenerate', 'FeedsController::regenerate/$1', ['as' => 'admin-feed-regenerate']);
});
