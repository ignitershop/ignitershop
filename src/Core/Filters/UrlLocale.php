<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Libraries\ShopLocales;
use Override;

/**
 * The language of a request from its URL: `/en/…` is English, a path
 * without a locale prefix is the shop's default language. A prefix of a
 * language that is not switched on answers 404, so a language appears
 * only once its translations are ready. Runs globally, before the
 * controller, so a module's routes need nothing for it. (A route group's
 * filters are merged with the filters of its routes, not replaced by
 * them; Tests\Unit\Core\RouteGroupFiltersTest pins that.)
 *
 * @internal
 */
final class UrlLocale implements FilterInterface
{
    /**
     * @param list<string>|null $arguments
     */
    #[Override]
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $segment = explode('/', ltrim($request->getPath(), '/'), 2)[0];

        if (! in_array($segment, ShopLocales::prefixed(), true)) {
            return null;
        }

        if (! ShopLocales::isEnabled($segment)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $request->setLocale($segment);
        service('language')->setLocale($segment);

        return null;
    }

    /**
     * @param list<string>|null $arguments
     */
    #[Override]
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
