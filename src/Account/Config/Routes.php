<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use IgniterShop\Core\Libraries\LocalisedRoutes;

/** @var RouteCollection $routes */

// The app Registrar applies the `session` filter to account*, so every
// route here needs a signed-in user. Address ids are checked against the
// signed-in customer; orders are addressed by their ULID only.
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->group('account', ['namespace' => 'IgniterShop\Account\Controllers'], static function (RouteCollection $routes) use ($as): void {
        $routes->get('/', 'DashboardController::index', ['as' => $as . 'account']);

        $routes->get('profile', 'ProfileController::index', ['as' => $as . 'account-profile']);
        $routes->post('profile', 'ProfileController::update', ['as' => $as . 'account-profile-update']);
        $routes->post('profile/consent', 'ProfileController::consent', ['as' => $as . 'account-consent']);
        $routes->post('profile/login-link', 'ProfileController::loginLink', ['as' => $as . 'account-login-link', 'filter' => 'account-throttle']);
        $routes->post('profile/password', 'ProfileController::password', ['as' => $as . 'account-password', 'filter' => 'account-throttle']);

        $routes->get('addresses', 'AddressController::index', ['as' => $as . 'account-addresses']);
        $routes->get('addresses/new', 'AddressController::new', ['as' => $as . 'account-address-new']);
        $routes->post('addresses', 'AddressController::create', ['as' => $as . 'account-address-create']);
        $routes->get('addresses/(:num)/edit', 'AddressController::edit/$1', ['as' => $as . 'account-address-edit']);
        $routes->post('addresses/(:num)', 'AddressController::update/$1', ['as' => $as . 'account-address-update']);
        $routes->post('addresses/(:num)/delete', 'AddressController::delete/$1', ['as' => $as . 'account-address-delete']);
        $routes->post('addresses/(:num)/default', 'AddressController::makeDefault/$1', ['as' => $as . 'account-address-default']);

        $routes->get('orders', 'OrderController::index', ['as' => $as . 'account-orders']);
        $routes->get('orders/([0-9A-HJKMNP-TV-Z]{26})', 'OrderController::show/$1', ['as' => $as . 'account-order']);

        $routes->get('privacy', 'PrivacyController::index', ['as' => $as . 'account-privacy']);
        $routes->get('privacy/export', 'PrivacyController::export', ['as' => $as . 'account-export']);
        $routes->get('privacy/delete', 'PrivacyController::confirmDelete', ['as' => $as . 'account-delete-confirm']);
        $routes->post('privacy/delete', 'PrivacyController::delete', ['as' => $as . 'account-delete', 'filter' => 'account-throttle']);
    });
});

// An account for a guest, from the order page (GuestAccountController). Every
// route is behind a signed URL of the order: the form on the order page, and
// the link mailed to the order's own address, whose page creates nothing until
// the button is pressed. Outside account*, so the `session` filter does not
// apply: the guest is not signed in.
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->post('orders/([0-9A-HJKMNP-TV-Z]{26})/account-link', '\IgniterShop\Account\Controllers\GuestAccountController::request/$1', ['as' => $as . 'order-account-request']);
    $routes->get('orders/([0-9A-HJKMNP-TV-Z]{26})/account/([0-9a-f]{64})', '\IgniterShop\Account\Controllers\GuestAccountController::confirm/$1/$2', ['as' => $as . 'order-account-confirm']);
    $routes->post('orders/([0-9A-HJKMNP-TV-Z]{26})/account/([0-9a-f]{64})', '\IgniterShop\Account\Controllers\GuestAccountController::create/$1/$2', ['as' => $as . 'order-account-create']);
});

// Staff exporting or erasing a customer's data from the admin customer
// detail. session and permission:admin.access already guard admin*; the
// export needs customers.manage, the erasure customers.anonymise
// (superadmins only), which the controller checks again before it acts.
$routes->group('admin/customers', ['filter' => 'permission:customers.manage', 'namespace' => 'IgniterShop\Account\Controllers\Admin'], static function (RouteCollection $routes): void {
    // The export is audited, so only from the shop's own pages (same-origin):
    // a link on another site must not record one in the staff member's name.
    $routes->get('(:num)/export', 'CustomerPrivacyController::export/$1', ['as' => 'admin-customer-export', 'filter' => 'same-origin']);
});

$routes->group('admin/customers', ['filter' => 'permission:customers.anonymise', 'namespace' => 'IgniterShop\Account\Controllers\Admin'], static function (RouteCollection $routes): void {
    $routes->get('(:num)/anonymise', 'CustomerPrivacyController::confirmAnonymise/$1', ['as' => 'admin-customer-anonymise-confirm']);
    $routes->post('(:num)/anonymise', 'CustomerPrivacyController::anonymise/$1', ['as' => 'admin-customer-anonymise']);
});
