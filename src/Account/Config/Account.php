<?php

declare(strict_types=1);

namespace IgniterShop\Account\Config;

use CodeIgniter\Config\BaseConfig;

class Account extends BaseConfig
{
    /**
     * Password changes and deletion requests (the routes behind the
     * `account-throttle` filter) one user may make per minute from one IP.
     */
    public int $sensitiveAttemptsPerMinute = 5;

    /**
     * Orders on the dashboard.
     */
    public int $recentOrders = 5;

    /**
     * Orders per page in the order history.
     */
    public int $ordersPerPage = 10;

    /**
     * Entries other domains add to the account navigation from their
     * Registrar (`Account()` returning `['navigation' => [...]]`; the list
     * is appended). Each has a key, a named route and the language key of
     * its label, and optionally a Tabler `icon` name for the phone menu (default
     * `point`); an entry whose route does not exist is left out.
     *
     * @var list<array{key: string, route: string, label: string, icon?: string}>
     */
    public array $navigation = [];
}
