<?php

declare(strict_types=1);

namespace IgniterShop\Users\Config;

use CodeIgniter\Shield\Config\AuthGroups as ShieldAuthGroups;

class AuthGroups extends ShieldAuthGroups
{
    /**
     * Groups whose members are staff: they log in with an e-mailed code
     * and are managed under admin/staff.
     *
     * @var list<string>
     */
    public const array STAFF_GROUPS = ['superadmin', 'admin'];

    /**
     * The group that manages staff. The last active member can't be
     * deactivated or moved to another group.
     */
    public const string SUPERADMIN = 'superadmin';

    /**
     * Everyone who registers in the shop is a customer.
     */
    public string $defaultGroup = 'customer';

    public array $groups = [
        'superadmin' => [
            'title'       => 'Super Admin',
            'description' => 'Full control of the shop, including staff accounts.',
        ],
        'admin' => [
            'title'       => 'Admin',
            'description' => 'Runs the shop: catalog, orders and customers.',
        ],
        'customer' => [
            'title'       => 'Customer',
            'description' => 'Shop customer with an account.',
        ],
    ];

    /**
     * @var array<string, string>
     */
    public array $permissions = [
        'admin.access'     => 'Can access the admin area',
        'admin.settings'   => 'Can change shop settings',
        'users.manage'     => 'Can manage staff accounts',
        'audit.view'       => 'Can read the audit log',
        'catalog.manage'   => 'Can manage products and categories',
        'orders.manage'    => 'Can manage orders',
        'customers.manage' => 'Can manage customers',
        // GDPR erasure from the admin cannot be undone and removes data a
        // later dispute might need, so it is for superadmins only.
        'customers.anonymise' => 'Can anonymise customers (GDPR erasure)',
        'pages.manage'        => 'Can manage content and legal pages',
        'discounts.manage'    => 'Can manage discounts and coupon codes',
        'reviews.manage'      => 'Can moderate and answer product reviews',
        'wishlist.manage'     => 'Can see wishlist insights and offer discounts to wishlist customers',
    ];

    /**
     * @var array<string, list<string>>
     */
    public array $matrix = [
        'superadmin' => [
            'admin.*',
            'users.*',
            'audit.*',
            'catalog.*',
            'orders.*',
            'customers.*',
            'pages.*',
            'discounts.*',
            'reviews.*',
            'wishlist.*',
        ],
        'admin' => [
            'admin.access',
            'catalog.*',
            'orders.*',
            'customers.manage',
            'pages.*',
            'discounts.*',
            'reviews.*',
            'wishlist.*',
        ],
        'customer' => [],
    ];
}
