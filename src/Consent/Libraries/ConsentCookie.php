<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Consent\Config\Consent as ConsentConfig;

/**
 * The first-party cookie with the visitor's choice: base64 of a small JSON
 * object, HttpOnly (the page tells the scripts the choice, see the
 * Consent cell), SameSite=Lax, Secure on HTTPS. A cookie that does not
 * parse counts as no choice.
 *
 * @internal
 */
final readonly class ConsentCookie
{
    private ConsentConfig $config;

    public function __construct(?ConsentConfig $config = null)
    {
        $this->config = $config ?? config(ConsentConfig::class);
    }

    public function read(RequestInterface $request): ?ConsentChoice
    {
        $raw = $request instanceof IncomingRequest ? $request->getCookie($this->config->cookieName) : null;

        if (! is_string($raw) || $raw === '' || strlen($raw) > 512) {
            return null;
        }

        $data = json_decode((string) base64_decode($raw, true), true);

        if (! is_array($data) || ! is_string($data['id'] ?? null) || preg_match('/\A[0-9A-HJKMNP-TV-Z]{26}\z/', $data['id']) !== 1) {
            return null;
        }

        $offered = ['analytics', 'marketing'];

        if (is_array($data['o'] ?? null)) {
            $offered = array_values(array_intersect($offered, $data['o']));
        }

        return new ConsentChoice(
            $data['id'],
            (int) ($data['v'] ?? 0),
            ($data['a'] ?? false) === true,
            ($data['m'] ?? false) === true,
            (int) ($data['t'] ?? 0),
            $offered,
        );
    }

    public function write(ResponseInterface $response, ConsentChoice $choice): void
    {
        $value = base64_encode((string) json_encode([
            'id' => $choice->id,
            'v'  => $choice->version,
            'a'  => $choice->analytics,
            'm'  => $choice->marketing,
            't'  => $choice->decidedAt,
            'o'  => $choice->offered,
        ]));

        $response->setCookie([
            'name'     => $this->config->cookieName,
            'value'    => $value,
            'expire'   => max(1, $this->config->lifetimeDays) * DAY,
            'path'     => '/',
            'secure'   => service('request')->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
