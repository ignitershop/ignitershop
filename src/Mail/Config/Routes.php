<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Settings › E-mail. session and permission:admin.access already guard
 * admin* (app Registrar); these routes also need admin.settings, because
 * they hold the SMTP login.
 *
 * @var RouteCollection $routes
 */
$routes->group('admin/mail', ['filter' => 'permission:admin.settings', 'namespace' => 'IgniterShop\Mail\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('/', 'MailController::edit', ['as' => 'admin-mail']);
    $routes->post('/', 'MailController::update', ['as' => 'admin-mail-update']);
    $routes->post('test', 'MailController::test', ['as' => 'admin-mail-test']);
});
