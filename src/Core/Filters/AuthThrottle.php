<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Libraries\ClientAddress;
use Override;

/**
 * Shield's auth-rates filter (10 requests a minute on the sign-in,
 * registration and login link pages), counted per client as every other
 * throttle of the platform: an IPv6 client by its /64 network, so it
 * cannot get past the limit by rotating addresses (see ClientAddress).
 *
 * Its own class rather than a subclass, since Shield's before() is typed
 * loosely, and its own alias, `auth-throttle`, rather than over Shield's
 * `auth-rates`, which would depend on the order the Registrars run in.
 *
 * @internal
 */
final class AuthThrottle implements FilterInterface
{
    /**
     * @param list<string>|null $arguments
     */
    #[Override]
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $throttler = service('throttler');

        if ($throttler->check('auth-' . ClientAddress::key($request->getIPAddress()), 10, MINUTE, 1) === false) {
            return service('response')->setStatusCode(
                ResponseInterface::HTTP_TOO_MANY_REQUESTS,
                lang('Auth.throttled', [$throttler->getTokenTime()]),
            );
        }

        return null;
    }

    /**
     * @param list<string>|null $arguments
     */
    #[Override]
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): ?ResponseInterface
    {
        return null;
    }
}
