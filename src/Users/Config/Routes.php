<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Declared before Shield's routes: the first binding for a path wins.
if (dev_login_enabled()) {
    $routes->post('login/dev/(:num)', '\IgniterShop\Users\Controllers\DevLoginController::login/$1', ['as' => 'dev-login']);
}

// Magic links go to the domain's controller: a neutral answer for unknown
// addresses, and a pending staff invite is not replaced. Logging out is a
// POST behind CSRF, so a link or an image elsewhere cannot log anyone out;
// Shield's own route is a GET.
service('auth')->routes($routes, ['except' => ['magic-link', 'logout']]);
$routes->post('logout', '\CodeIgniter\Shield\Controllers\LoginController::logoutAction', ['as' => 'logout']);
$routes->get('login/magic-link', '\IgniterShop\Users\Controllers\MagicLinkController::loginView', ['as' => 'magic-link']);
$routes->post('login/magic-link', '\IgniterShop\Users\Controllers\MagicLinkController::loginAction');
$routes->get('login/verify-magic-link', '\IgniterShop\Users\Controllers\MagicLinkController::verify', ['as' => 'verify-magic-link']);

// A new password after a forced reset (Auth::$redirects['force_reset']).
$routes->get('password/set', '\IgniterShop\Users\Controllers\PasswordController::show', ['as' => 'password-set', 'filter' => 'session']);
$routes->post('password/set', '\IgniterShop\Users\Controllers\PasswordController::update', ['filter' => 'session']);

/*
 * Staff accounts. session and permission:admin.access already guard
 * admin* (app Registrar); these routes also need users.manage.
 */
$routes->group('admin/staff', ['filter' => 'permission:users.manage', 'namespace' => 'IgniterShop\Users\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'StaffController::index', ['as' => 'admin-staff']);
    $routes->get('new', 'StaffController::new', ['as' => 'admin-staff-new']);
    $routes->post('/', 'StaffController::create', ['as' => 'admin-staff-create']);
    $routes->post('(:num)/group', 'StaffController::group/$1', ['as' => 'admin-staff-group']);
    $routes->post('(:num)/deactivate', 'StaffController::deactivate/$1', ['as' => 'admin-staff-deactivate']);
    $routes->post('(:num)/activate', 'StaffController::activate/$1', ['as' => 'admin-staff-activate']);
    $routes->post('(:num)/force-reset', 'StaffController::forceReset/$1', ['as' => 'admin-staff-force-reset']);
});

/*
 * The signed-in staff member's own profile: every staff member, no further
 * permission (session and permission:admin.access guard admin*).
 */
$routes->get('admin/profile', '\\IgniterShop\\Users\\Controllers\\Admin\\ProfileController::index', ['as' => 'admin-profile']);
$routes->post('admin/profile/password', '\\IgniterShop\\Users\\Controllers\\Admin\\ProfileController::password', ['as' => 'admin-profile-password']);
