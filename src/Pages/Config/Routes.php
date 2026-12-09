<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/**
 * Storefront: a published page by its slug in the current locale.
 *
 * @var RouteCollection $routes
 */
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->get('page/(:segment)', '\IgniterShop\Pages\Controllers\PageController::show/$1', ['as' => $as . 'page']);
});

/*
 * Admin. session and permission:admin.access already guard admin* (app
 * Registrar); these routes also need pages.manage.
 */
$routes->group('admin/pages', ['filter' => 'permission:pages.manage', 'namespace' => 'IgniterShop\Pages\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'PageController::index', ['as' => 'admin-pages']);
    $routes->get('new', 'PageController::new', ['as' => 'admin-page-new']);
    $routes->post('/', 'PageController::create', ['as' => 'admin-page-create']);
    $routes->post('save-publish', 'PageController::createAndPublish', ['as' => 'admin-page-create-publish']);
    $routes->get('(:num)', 'PageController::edit/$1', ['as' => 'admin-page-edit']);
    $routes->post('(:num)', 'PageController::update/$1', ['as' => 'admin-page-update']);
    $routes->post('(:num)/save-publish', 'PageController::updateAndPublish/$1', ['as' => 'admin-page-update-publish']);
    $routes->post('(:num)/publish', 'PageController::publish/$1', ['as' => 'admin-page-publish']);
    $routes->post('(:num)/unpublish', 'PageController::unpublish/$1', ['as' => 'admin-page-unpublish']);
    $routes->post('(:num)/delete', 'PageController::delete/$1', ['as' => 'admin-page-delete']);
    $routes->get('(:num)/versions/(:num)', 'PageController::version/$1/$2', ['as' => 'admin-page-version']);
});
