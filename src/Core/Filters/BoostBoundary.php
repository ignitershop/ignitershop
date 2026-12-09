<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Override;

/**
 * Keeps hx-boost safe across the whole site.
 *
 * Boosted navigation swaps only the <body>, so it must fall back to a full
 * page load (HX-Redirect to the same URL) when:
 * - the response belongs to the other layout (shop vs admin: different CSS
 *   and scripts in <head>), e.g. a boosted login that redirects to /admin;
 * - the response is not an HTML page (PDF invoice, JSON export, XML);
 * - the response is an error page, which htmx would not swap at all.
 *
 * @internal
 */
final class BoostBoundary implements FilterInterface
{
    #[Override]
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    #[Override]
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // A controller that already chose where to go (HX-Redirect) keeps it
        if (! $request instanceof IncomingRequest || $request->getHeaderLine('HX-Boosted') !== 'true' || $response->hasHeader('HX-Redirect')) {
            return null;
        }

        $current = (string) parse_url($request->getHeaderLine('HX-Current-URL'), PHP_URL_PATH);
        $target  = '/' . ltrim($request->getUri()->getPath(), '/');

        $crossesLayout = self::area($current) !== self::area($target);
        // No Content-Type yet means the framework default, text/html
        $contentType = strtolower($response->getHeaderLine('Content-Type'));
        $notHtml     = $contentType !== '' && ! str_contains($contentType, 'text/html');
        $isError     = $response->getStatusCode() >= 400;

        if (! $crossesLayout && ! $notHtml && ! $isError) {
            return null;
        }

        return $response
            ->setStatusCode(200)
            ->setHeader('HX-Redirect', (string) current_url(true))
            ->setBody('');
    }

    /**
     * The admin has its own layout (Tabler); everything else uses the shop layout.
     */
    private static function area(string $path): string
    {
        $path = trim($path, '/');

        return $path === 'admin' || str_starts_with($path, 'admin/') ? 'admin' : 'shop';
    }
}
