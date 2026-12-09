<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * The audit log. session and permission:admin.access already guard admin*
 * (app Registrar); this route also needs audit.view (superadmins).
 *
 * @var RouteCollection $routes
 */
$routes->get('admin/audit', '\IgniterShop\Audit\Controllers\Admin\AuditController::index', ['as' => 'admin-audit', 'filter' => 'permission:audit.view']);
