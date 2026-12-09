<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Libraries\ClientAddress;
use IgniterShop\Reviews\Config\Reviews as ReviewsConfig;

/**
 * Limits review submissions per IP address (Reviews::$attemptsPerMinute).
 * Answers 429 Too Many Requests.
 *
 * @internal
 */
final class ReviewThrottle implements FilterInterface
{
    /**
     * @param list<string>|null $arguments
     */
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        $limit = config(ReviewsConfig::class)->attemptsPerMinute;

        if (service('throttler')->check('reviews-' . ClientAddress::key($request->getIPAddress()), $limit, MINUTE) === false) {
            return service('response')
                ->setStatusCode(ResponseInterface::HTTP_TOO_MANY_REQUESTS)
                ->setHeader('Retry-After', '60')
                ->setBody(lang('Reviews.errors.tooMany'));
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
