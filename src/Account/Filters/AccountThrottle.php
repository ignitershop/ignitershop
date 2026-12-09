<?php

declare(strict_types=1);

namespace IgniterShop\Account\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Account\Config\Account as AccountConfig;
use IgniterShop\Core\Libraries\ClientAddress;

/**
 * Limits the account actions that check the current password (password
 * change, deletion request) per user and IP address, so a stolen session
 * cannot be used to guess the password. Answers 429 Too Many Requests.
 *
 * @internal
 */
final class AccountThrottle implements FilterInterface
{
    /**
     * @param list<string>|null $arguments
     */
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        $limit = config(AccountConfig::class)->sensitiveAttemptsPerMinute;
        $key   = 'account-' . md5(ClientAddress::bucket($request->getIPAddress()) . '|' . auth()->id());

        if (service('throttler')->check($key, $limit, MINUTE) === false) {
            log_message('warning', 'Account: throttled {ip}', ['ip' => $request->getIPAddress()]);

            return service('response')
                ->setStatusCode(ResponseInterface::HTTP_TOO_MANY_REQUESTS)
                ->setHeader('Retry-After', '60')
                ->setBody(lang('Account.tooManyRequests'));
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
