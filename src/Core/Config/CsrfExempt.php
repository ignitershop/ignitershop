<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Paths the global CSRF filter skips (the `except` list of `csrf` in
 * IgniterShop\Core\Config\Registrar::Filters()). CSRF is session-based, so
 * it also starts a session on every request it runs for.
 *
 * Two kinds of paths belong here:
 *
 * - read-only endpoints without forms that must not touch the session:
 *   probes, crawler files, feeds, public file downloads;
 * - POST endpoints called by another system that cannot send a token:
 *   webhooks and one-click unsubscribe. Each of them MUST authenticate the
 *   caller itself (a signature over the body, a signed URL, the payment
 *   driver's own check); an entry here is no protection, only an opt-out.
 *
 * A domain or package adds its own from its Registrar, because a domain
 * Registrar must never return `globals` for Filters:
 *
 *     public static function CsrfExempt(): array
 *     {
 *         return ['paths' => ['myservice/webhook']];
 *     }
 *
 * (a list is appended to this one). Paths are written as in
 * Config\Filters: relative to the base URL, `*` as a wildcard.
 */
class CsrfExempt extends BaseConfig
{
    /**
     * @var list<string>
     */
    public array $paths = [
        'health',
        'sitemap.xml',
        'robots.txt',
        'feeds/*',
        'payments/notify/*',
        'files/*',
        'cart/unsubscribe/*',
        'wishlist/unsubscribe/*',
    ];
}
