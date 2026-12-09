<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Sends a Permissions-Policy header that turns off browser features the
 * shop never uses, so neither its own pages nor anything embedded in them
 * can ask for the camera, microphone, location or the Payment Request API
 * (bank transfer and cash on delivery need none of them).
 *
 * @internal
 */
final class PermissionsPolicy implements FilterInterface
{
    public const string HEADER = 'Permissions-Policy';
    public const string POLICY = 'camera=(), microphone=(), geolocation=(), payment=()';

    /**
     * @param list<string>|null $arguments
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    /**
     * @param list<string>|null $arguments
     *
     * @return ResponseInterface
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (! $response->hasHeader(self::HEADER)) {
            $response->setHeader(self::HEADER, self::POLICY);
        }

        return $response;
    }
}
