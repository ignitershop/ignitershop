<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/**
 * Storefront. The segments are English and the same in every locale; the
 * slug is resolved in the current locale. A category's address is the path
 * of its slugs (`c/home/kitchen`).
 *
 * @var RouteCollection $routes
 */
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->get('/', '\IgniterShop\Shop\Controllers\HomeController::index', ['as' => $as . 'home']);
    $routes->get('about', '\IgniterShop\Shop\Controllers\AboutController::index', ['as' => $as . 'about']);
    $routes->get('c/(:any)', '\IgniterShop\Shop\Controllers\CategoryController::show/$1', ['as' => $as . 'shop-category']);
    $routes->get('p/(:segment)', '\IgniterShop\Shop\Controllers\ProductController::show/$1', ['as' => $as . 'shop-product']);
    $routes->get('search', '\IgniterShop\Shop\Controllers\SearchController::index', ['as' => $as . 'search', 'filter' => 'search-throttle']);
    $routes->get('search/suggest', '\IgniterShop\Shop\Controllers\SearchController::suggest', ['as' => $as . 'search-suggest', 'filter' => 'search-throttle']);
});
$routes->get('sitemap.xml', '\IgniterShop\Shop\Controllers\SeoController::sitemap', ['as' => 'sitemap']);
$routes->get('robots.txt', '\IgniterShop\Shop\Controllers\SeoController::robots', ['as' => 'robots']);

/*
 * Settings › Shop. session and permission:admin.access already guard
 * admin* (app Registrar); these routes also need admin.settings.
 */
$routes->group('admin/menu', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Shop\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'MenuSettingsController::edit', ['as' => 'admin-menu-settings']);
    $routes->post('/', 'MenuSettingsController::update', ['as' => 'admin-menu-settings-update']);
});

$routes->group('admin/about-page', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Shop\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'AboutSettingsController::edit', ['as' => 'admin-about-settings']);
    $routes->post('/', 'AboutSettingsController::update', ['as' => 'admin-about-settings-update']);
});

$routes->group('admin/home-page', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Shop\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'HomeSettingsController::edit', ['as' => 'admin-home-settings']);
    $routes->post('/', 'HomeSettingsController::update', ['as' => 'admin-home-settings-update']);
});

$routes->group('admin/shop', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Shop\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'ShopSettingsController::edit', ['as' => 'admin-shop-settings']);
    $routes->post('/', 'ShopSettingsController::update', ['as' => 'admin-shop-settings-update']);
});

$routes->group('admin/site-images', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Shop\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'SiteImagesController::index', ['as' => 'admin-site-images']);
});
