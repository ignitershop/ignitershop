<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use Closure;
use CodeIgniter\Router\RouteCollection;

/**
 * Registers storefront routes once for the default locale and again under
 * a prefix for every other supported one:
 *
 *     LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
 *         $routes->get('p/(:segment)', '…::show/$1', ['as' => $as . 'shop-product']);
 *     });
 *
 * gives `p/(:segment)` named `shop-product` and `en/p/(:segment)` named
 * `en:shop-product`. The global `url-locale` filter sets the request
 * locale from the prefix; route_to() and url_to() (src/Core/Common.php) pick
 * the variant of the current locale, so views keep naming the plain route.
 *
 * Use it for pages people see in their language (catalogue, cart,
 * checkout, account, forms). Leave webhooks, feeds, files, the sitemap and
 * the admin out.
 */
final class LocalisedRoutes
{
    /**
     * @param Closure(RouteCollection, string): void $define receives the collection and the prefix for route names
     */
    public static function add(RouteCollection $routes, Closure $define): void
    {
        $define($routes, '');

        foreach (ShopLocales::prefixed() as $locale) {
            $routes->group($locale, static function (RouteCollection $routes) use ($define, $locale): void {
                $define($routes, $locale . ':');
            });
        }
    }
}
