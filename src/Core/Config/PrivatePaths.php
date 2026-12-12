<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * The first path segments of pages that are not content: per-visitor or
 * private pages that search engines should neither index nor crawl. One
 * list drives both signals: the `X-Robots-Tag: noindex, nofollow` header
 * the `noindex` filter adds to a response that sets no robots header of its
 * own, and the `Disallow` lines of robots.txt (each also under every
 * language prefix, `/en/cart`).
 *
 * A domain or package adds its own from its Registrar:
 *
 *     public static function PrivatePaths(): array
 *     {
 *         return ['paths' => ['my-private-area']];
 *     }
 *
 * (a list is appended to this one). A page that wants to be indexed
 * regardless, or to say something else, sets its own `X-Robots-Tag`.
 */
class PrivatePaths extends BaseConfig
{
    /**
     * @var list<string>
     */
    public array $paths = [
        'admin',
        'cart',
        'checkout',
        'login',
        'register',
        'auth',
        'password',
        'account',
        'orders',
        'payments',
        'wishlist',
        'withdrawal',
        'complaint',
    ];
}
