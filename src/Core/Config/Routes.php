<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Container health check: JSON, no session, no auth.
$routes->get('health', '\IgniterShop\Core\Controllers\HealthController::index', ['as' => 'health']);
