<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Refuses a request another site started (Fetch Metadata), for GET routes
 * with a side effect that must come from the shop's own pages, such as a
 * download that is recorded. The session cookie is SameSite=Lax, so a
 * link on another site would otherwise run them as the signed-in user.
 *
 * Browsers send Sec-Fetch-Site on every request: `same-origin` from the
 * shop's pages, `none` when the user typed the address or opened a
 * bookmark. Any other value is refused with a 403. A request without the
 * header (an old browser, a script) passes, as the route's other filters
 * still apply.
 *
 * @internal
 */
final class SameOriginRequest implements FilterInterface
{
    public const string HEADER = 'Sec-Fetch-Site';

    /**
     * @var list<string>
     */
    public const array ALLOWED = ['same-origin', 'none'];

    /**
     * @param list<string>|null $arguments
     *
     * @return ResponseInterface|null
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $site = $request->getHeaderLine(self::HEADER);

        if ($site === '' || in_array(strtolower($site), self::ALLOWED, true)) {
            return null;
        }

        return service('response')
            ->setStatusCode(403)
            ->setContentType('text/plain', 'UTF-8')
            ->setBody(lang('ErrorPages.crossSiteRefused'));
    }

    /**
     * @param list<string>|null $arguments
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
