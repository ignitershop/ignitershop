<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Local development shortcuts: the dev users (`<name>@<host>`, see email()) and the
 * one-click sign-in as them on the login page.
 *
 * They only work in the development environment when app.baseURL points
 * at this host, and only for requests from this machine to this host, so a
 * production server switched to development by mistake, or a development
 * install reachable from the network, does not expose them. See
 * dev_login_enabled().
 */
class Dev extends BaseConfig
{
    /**
     * Host name of the local development site, without scheme or port
     * (`.env`: `dev.host = myshop.test`, or the installation's Registrar).
     * An empty string turns the shortcuts off everywhere.
     */
    public string $host = 'shop.test';

    /**
     * The dev users, user name => their groups. Each signs in as
     * `<name>@<host>`, or `<name>@<host>.test` when that is not a valid
     * address (`Dev::email()`). The seeder creates the missing ones and never
     * touches an existing account with such an address, and only an
     * account in its listed groups is offered for one-click login.
     *
     * @var array<string, list<string>>
     */
    public array $users = [
        'superadmin' => ['superadmin'],
        'admin'      => ['admin'],
        'customer'   => ['customer'],
    ];

    /**
     * The e-mail address of a dev user: the host as the domain, or
     * `<host>.test` when that makes no valid address (a host without a dot
     * such as `localhost`, or an IP), as the customer records need one.
     */
    public function email(string $username): string
    {
        $domain = filter_var($username . '@' . $this->host, FILTER_VALIDATE_EMAIL) !== false ? $this->host : $this->host . '.test';

        return $username . '@' . $domain;
    }
}
