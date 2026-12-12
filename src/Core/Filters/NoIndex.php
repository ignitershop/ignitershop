<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Config\PrivatePaths;
use IgniterShop\Core\Libraries\ShopLocales;
use Override;

/**
 * Keeps private pages (cart, checkout, sign-in, account, order and return
 * forms, wishlist, see PrivatePaths) out of search results with an
 * `X-Robots-Tag: noindex, nofollow` header, in one place instead of a tag
 * in every view. A response that already sets the header keeps its own.
 *
 * @internal
 */
final class NoIndex implements FilterInterface
{
    public const string HEADER = 'X-Robots-Tag';
    public const string VALUE  = 'noindex, nofollow';

    /**
     * @param list<string>|null $arguments
     */
    #[Override]
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    /**
     * @param list<string>|null $arguments
     */
    #[Override]
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (! $request instanceof IncomingRequest || $response->hasHeader(self::HEADER)) {
            return null;
        }

        $segments = explode('/', ltrim($request->getPath(), '/'));

        // `/en/cart` is the cart in English
        if (in_array($segments[0] ?? '', ShopLocales::prefixed(), true)) {
            array_shift($segments);
        }

        if (in_array($segments[0] ?? '', config(PrivatePaths::class)->paths, true)) {
            $response->setHeader(self::HEADER, self::VALUE);
        }

        return $response;
    }
}
