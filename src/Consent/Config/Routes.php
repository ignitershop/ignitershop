<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/** @var RouteCollection $routes */

// Cookie settings: change or withdraw consent at any time (footer link)
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->get('cookies', '\IgniterShop\Consent\Controllers\ConsentController::edit', ['as' => $as . 'consent-settings']);
    $routes->post('cookies', '\IgniterShop\Consent\Controllers\ConsentController::save', ['as' => $as . 'consent-save']);
});

/*
 * Marketing › Cookies and measuring. session and permission:admin.access
 * already guard admin* (app Registrar); the tool ids need admin.settings.
 */
$routes->group('admin/consent', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Consent\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'ConsentSettingsController::edit', ['as' => 'admin-consent']);
    $routes->post('/', 'ConsentSettingsController::update', ['as' => 'admin-consent-update']);
});
