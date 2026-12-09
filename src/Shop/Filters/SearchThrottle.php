<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Libraries\ClientAddress;
use IgniterShop\Search\Config\Search as SearchConfig;

/**
 * Limits the storefront search (the results page and the live results)
 * per IP address (Search::$requestsPerMinute), so scripts cannot load the
 * database or the search engine with queries. Answers 429.
 *
 * @internal
 */
final class SearchThrottle implements FilterInterface
{
    /**
     * @param list<string>|null $arguments
     */
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        $limit = config(SearchConfig::class)->requestsPerMinute;
        $key   = 'search-' . ClientAddress::key($request->getIPAddress());

        if (service('throttler')->check($key, $limit, MINUTE) === false) {
            log_message('warning', 'Search: throttled {ip}', ['ip' => $request->getIPAddress()]);

            return service('response')
                ->setStatusCode(ResponseInterface::HTTP_TOO_MANY_REQUESTS)
                ->setHeader('Retry-After', '60')
                ->setBody(lang('Shop.search.throttled'));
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
