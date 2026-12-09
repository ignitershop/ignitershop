<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * session and permission:admin.access already guard admin* (app
 * Registrar); the languages also need admin.settings.
 *
 * @var RouteCollection $routes
 */
$routes->group('admin/settings/languages', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Languages\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'LanguageController::index', ['as' => 'admin-languages']);
    $routes->post('/', 'LanguageController::update', ['as' => 'admin-languages-update']);
});
