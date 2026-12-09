<?php

declare(strict_types=1);

use CodeIgniter\HTTP\IncomingRequest;
use Config\App;
use IgniterShop\Core\Config\Dev;
use IgniterShop\Core\Libraries\ClientAddress;

if (! function_exists('dev_login_enabled')) {
    /**
     * Whether dev users and one-click login as them are allowed.
     *
     * Requires both the development environment and a base URL on the
     * local development host (IgniterShop\Core\Config\Dev::$host), so
     * switching a production server to development does not expose them.
     * A web request must also come from this machine (a loopback address)
     * and name that host, so a development install reachable from the
     * network (a public IP, a proxy in front of it) does not offer them
     * either. On the command line only the environment and base URL count.
     *
     * @param string|null          $environment The environment to decide for; the running one when null
     * @param IncomingRequest|null $request     The web request to decide for; the current one when null
     */
    function dev_login_enabled(?string $environment = null, ?IncomingRequest $request = null): bool
    {
        if (($environment ?? ENVIRONMENT) !== 'development') {
            return false;
        }

        $host = config(Dev::class)->host;

        if ($host === '' || parse_url(config(App::class)->baseURL, PHP_URL_HOST) !== $host) {
            return false;
        }

        if ($request === null) {
            if (is_cli()) {
                return true;
            }

            $current = service('request');

            if (! $current instanceof IncomingRequest) {
                return true;
            }

            $request = $current;
        }

        $requestHost = parse_url('http://' . $request->getHeaderLine('Host'), PHP_URL_HOST);

        return is_string($requestHost)
            && strtolower($requestHost) === strtolower($host)
            && ClientAddress::isLoopback($request->getIPAddress());
    }
}
