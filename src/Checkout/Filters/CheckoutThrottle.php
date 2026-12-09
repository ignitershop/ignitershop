<?php

declare(strict_types=1);

namespace IgniterShop\Checkout\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Checkout\Config\Checkout as CheckoutConfig;
use IgniterShop\Core\Libraries\ClientAddress;

/**
 * Limits checkout requests per IP address, answering 429 Too Many Requests:
 *
 * - without arguments, order attempts (Checkout::$attemptsPerMinute), so
 *   nobody can hammer stock or the order numbers with scripted orders;
 * - `checkout-throttle:updates`, the checkout form's background POSTs
 *   (Checkout::$updatesPerMinute), counted per route, so they cannot be
 *   used to flood the carrier's API or the carts table.
 *
 * @internal
 */
final class CheckoutThrottle implements FilterInterface
{
    /**
     * @param list<string>|null $arguments
     */
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        $config  = config(CheckoutConfig::class);
        $updates = in_array('updates', $arguments ?? [], true);
        $limit   = $updates ? $config->updatesPerMinute : $config->attemptsPerMinute;
        $key     = $updates
            ? 'checkout-updates-' . md5(ClientAddress::bucket($request->getIPAddress()) . '|' . $request->getUri()->getPath())
            : 'checkout-' . ClientAddress::key($request->getIPAddress());

        if (service('throttler')->check($key, $limit, MINUTE) === false) {
            log_message('warning', 'Checkout: throttled {ip}', ['ip' => $request->getIPAddress()]);

            return service('response')
                ->setStatusCode(ResponseInterface::HTTP_TOO_MANY_REQUESTS)
                ->setHeader('Retry-After', '60')
                ->setBody(lang($updates ? 'Checkout.tooManyUpdates' : 'Checkout.tooManyRequests'));
        }

        return null;
    }

    /**
     * @param list<string>|null $arguments
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): ?ResponseInterface
    {
        return null;
    }
}
