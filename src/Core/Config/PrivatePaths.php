<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Private or per-visitor pages that search engines should not index.
 *
 * - `$paths`: first path segments (also under a language prefix, `/en/cart`)
 *   that get `X-Robots-Tag: noindex, nofollow` from the `noindex` filter,
 *   unless the response sets a robots header of its own. The pages stay
 *   crawlable on purpose: a crawler never sees a noindex on a URL robots.txt
 *   forbids, so a page that is already indexed would stay in the results.
 * - `$disallow`: paths robots.txt forbids outright, as written (no language
 *   prefixes). Only what has no use for a crawler, such as the admin, which
 *   is not localised. Add a path here only once it is out of the index.
 *
 * A domain or package adds its own from its Registrar:
 *
 *     public static function PrivatePaths(): array
 *     {
 *         return ['paths' => ['my-private-area']];
 *     }
 *
 * (lists are appended to these). A page that wants to be indexed regardless,
 * or to say something else, sets its own `X-Robots-Tag`.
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

    /**
     * @var list<string>
     */
    public array $disallow = ['admin'];
}
