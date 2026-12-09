<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Libraries\ClientAddress;
use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;

/**
 * Limits the public request POSTs (request, accept a quote) per IP
 * address, so the form cannot flood the seller's mailbox or the photo
 * storage. Answers 429.
 *
 * @internal
 */
final class InquiryThrottle implements FilterInterface
{
    /**
     * @param list<string>|null $arguments
     */
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        $limit = config(InquiriesConfig::class)->attemptsPerMinute;
        $key   = 'inquiries-' . ClientAddress::key($request->getIPAddress());

        if (service('throttler')->check($key, $limit, MINUTE) === false) {
            log_message('warning', 'Inquiries: throttled {ip}', ['ip' => $request->getIPAddress()]);

            return service('response')
                ->setStatusCode(ResponseInterface::HTTP_TOO_MANY_REQUESTS)
                ->setHeader('Retry-After', '60')
                ->setBody(lang('Inquiries.tooManyRequests'));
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
