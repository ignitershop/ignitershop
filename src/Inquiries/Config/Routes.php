<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/** @var RouteCollection $routes */

// The request forms belong to the packages that register a request type
// (their POST rate limited per IP with the filter inquiries-throttle, see
// docs/inquiries.md). The quote page and its accept POST open only through
// the signed link e-mailed to the customer.
$inquiryUlid = '([0-9A-HJKMNP-TV-Z]{26})';

LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as) use ($inquiryUlid): void {
    $routes->group('', ['namespace' => 'IgniterShop\Inquiries\Controllers'], static function (RouteCollection $routes) use ($inquiryUlid, $as): void {
        $routes->get('quotes/' . $inquiryUlid, 'QuoteController::show/$1', ['as' => $as . 'quote']);
        $routes->post('quotes/' . $inquiryUlid . '/accept', 'QuoteController::accept/$1', ['as' => $as . 'quote-accept', 'filter' => 'inquiries-throttle']);
    });
});

// Admin. session and permission:admin.access already guard admin* (app
// Registrar); quotes turn into orders, so they need orders.manage, the
// settings also admin.settings (group and route filters add up).
$routes->group('admin', ['filter' => 'permission:orders.manage', 'namespace' => 'IgniterShop\Inquiries\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('inquiries', 'InquiryController::index', ['as' => 'admin-inquiries']);
    $routes->get('inquiries/settings', 'InquirySettingsController::edit', ['as' => 'admin-inquiry-settings', 'filter' => 'permission:admin.settings']);
    $routes->post('inquiries/settings', 'InquirySettingsController::update', ['as' => 'admin-inquiry-settings-update', 'filter' => 'permission:admin.settings']);
    $routes->get('inquiries/(:num)', 'InquiryController::show/$1', ['as' => 'admin-inquiry-show']);
    $routes->get('inquiries/(:num)/photos/(:num)', 'InquiryController::photo/$1/$2', ['as' => 'admin-inquiry-photo']);
    $routes->post('inquiries/(:num)/quote', 'InquiryController::quote/$1', ['as' => 'admin-inquiry-quote']);
    $routes->post('inquiries/(:num)/decline', 'InquiryController::decline/$1', ['as' => 'admin-inquiry-decline']);
});
