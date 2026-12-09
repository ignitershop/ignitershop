<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\DebugToolbar as BaseDebugToolbar;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Override;

/**
 * The framework's debug toolbar filter, giving a response without a body
 * (a redirect) an empty one first. The toolbar of michalsn/codeigniter-htmx
 * (2.3) looks for `<head>` in the body without the framework's string cast,
 * so every redirect in development logged a str_contains() deprecation.
 *
 * @internal
 */
final class DebugToolbar extends BaseDebugToolbar
{
    /**
     * @param list<string>|null $arguments
     */
    #[Override]
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if ($response->getBody() === null) {
            $response->setBody('');
        }

        return parent::after($request, $response, $arguments);
    }
}
