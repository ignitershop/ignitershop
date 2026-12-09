<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Libraries\ClientAddress;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;

/**
 * Limits the public withdrawal and complaint POSTs (order lookup, submit)
 * per IP address, so order numbers and e-mails cannot be guessed and the
 * forms cannot be used to flood the mailbox. Answers 429.
 *
 * @internal
 */
final class ReturnsThrottle implements FilterInterface
{
    /**
     * @param list<string>|null $arguments
     */
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        $limit = config(ReturnsConfig::class)->attemptsPerMinute;
        $key   = 'returns-' . ClientAddress::key($request->getIPAddress());

        if (service('throttler')->check($key, $limit, MINUTE) === false) {
            log_message('warning', 'Returns: throttled {ip}', ['ip' => $request->getIPAddress()]);

            return service('response')
                ->setStatusCode(ResponseInterface::HTTP_TOO_MANY_REQUESTS)
                ->setHeader('Retry-After', '60')
                ->setBody(lang('Returns.tooManyRequests'));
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
