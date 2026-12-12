<?php

declare(strict_types=1);

namespace IgniterShop\Account\Libraries;

use IgniterShop\Account\Config\Account;

/**
 * The entries of the account navigation: the sidebar on wide screens and
 * the menu below the dashboard on phones are built from the same list.
 * The core pages come first, then the entries other domains add through
 * `Account::$navigation` (an entry whose route does not exist is left
 * out), privacy last.
 *
 * @internal
 */
final class Navigation
{
    private const array ICONS = [
        'dashboard' => 'layout-dashboard',
        'profile'   => 'user',
        'addresses' => 'address-book',
        'orders'    => 'package',
        'privacy'   => 'lock',
    ];

    /**
     * @return array<string, array{route: string, label: string, icon: string}> by navigation key
     */
    public function items(): array
    {
        $items = [
            'dashboard' => ['route' => 'account', 'label' => 'Account.nav.dashboard'],
            'profile'   => ['route' => 'account-profile', 'label' => 'Account.nav.profile'],
            'addresses' => ['route' => 'account-addresses', 'label' => 'Account.nav.addresses'],
            'orders'    => ['route' => 'account-orders', 'label' => 'Account.nav.orders'],
        ];

        foreach (config(Account::class)->navigation as $extra) {
            if (route_to($extra['route']) !== false) {
                $items[$extra['key']] = ['route' => $extra['route'], 'label' => $extra['label'], 'icon' => $extra['icon'] ?? 'point'];
            }
        }

        $items['privacy'] = ['route' => 'account-privacy', 'label' => 'Account.nav.privacy'];

        $result = [];

        foreach ($items as $key => $item) {
            $result[$key] = $item + ['icon' => self::ICONS[$key] ?? 'point'];
        }

        return $result;
    }
}
