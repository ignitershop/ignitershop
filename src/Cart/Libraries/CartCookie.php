<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Cart\Config\Cart as CartConfig;

/**
 * The cookie that remembers a visitor's cart. It holds only the cart's
 * ULID (`public_id`), is httponly and SameSite=Lax, and is secure whenever
 * the app's Cookie config is (production).
 *
 * @internal
 */
final readonly class CartCookie
{
    /**
     * A ULID in Crockford base32.
     */
    public const string PATTERN = '/^[0-9A-HJKMNP-TV-Z]{26}$/';

    private CartConfig $config;

    public function __construct(?CartConfig $config = null)
    {
        $this->config = $config ?? config(CartConfig::class);
    }

    /**
     * The public id from the request, or null when there is none or it is
     * not a well-formed ULID.
     */
    public function read(): ?string
    {
        $request = service('request');

        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $value = $request->getCookie($this->config->cookieName);

        return is_string($value) && preg_match(self::PATTERN, $value) === 1 ? $value : null;
    }

    public function write(string $publicId): void
    {
        $this->response()->setCookie(
            name: $this->config->cookieName,
            value: $publicId,
            expire: $this->config->lifetimeDays * DAY,
            secure: config('Cookie')->secure,
            httponly: true,
            samesite: 'Lax',
        );
    }

    public function forget(): void
    {
        $this->response()->deleteCookie($this->config->cookieName);
    }

    private function response(): ResponseInterface
    {
        return service('response');
    }
}
