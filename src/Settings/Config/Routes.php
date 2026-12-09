<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Shop settings. session and permission:admin.access already guard admin*
 * (app Registrar); these routes also need admin.settings.
 *
 * @var RouteCollection $routes
 */
$routes->group('admin/settings', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Settings\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'SettingsController::edit', ['as' => 'admin-settings']);
    $routes->post('/', 'SettingsController::update', ['as' => 'admin-settings-update']);
});
