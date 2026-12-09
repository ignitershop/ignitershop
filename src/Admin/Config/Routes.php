<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * session and permission:admin.access already guard admin* (app Registrar).
 *
 * @var RouteCollection $routes
 */
$routes->get('admin', '\IgniterShop\Admin\Controllers\DashboardController::index', ['as' => 'admin-dashboard']);
// Global search of the command palette (Ctrl+K); every provider checks its own permission
$routes->get('admin/search', '\IgniterShop\Admin\Controllers\SearchController::index', ['as' => 'admin-search']);
// The primary colour from the settings; a stylesheet, as the CSP allows no inline style
$routes->get('admin/theme.css', '\IgniterShop\Admin\Controllers\ThemeController::css', ['as' => 'admin-theme-css']);
