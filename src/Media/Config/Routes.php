<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Stored files. `files/…`, not `media/…`: the web server serves /media/*
 * as static image renditions and never passes it to PHP.
 *
 * @var RouteCollection $routes
 */
$mediaUlid = '([0-9A-HJKMNP-TV-Z]{26})';

$routes->get('files/' . $mediaUlid . '/([^/]{1,120})', '\IgniterShop\Media\Controllers\MediaController::show/$1/$2', ['as' => 'media-file']);

// session and permission:admin.access guard admin* (app Registrar); the
// file's owning domain decides the rest.
$routes->get('admin/media/' . $mediaUlid, '\IgniterShop\Media\Controllers\Admin\MediaController::show/$1', ['as' => 'admin-media-file']);
