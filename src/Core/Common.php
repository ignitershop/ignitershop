<?php

declare(strict_types=1);

/**
 * Framework functions IgniterShop replaces. The installation's
 * app/Common.php requires this file, which CodeIgniter loads before its own
 * system/Common.php, so these definitions win.
 */

use IgniterShop\Core\Libraries\ShopLocales;

if (! function_exists('route_to')) {
    /**
     * The path of a named route, in the language of the current request:
     * on an English page `route_to('shop-product', 'tote-bag')` gives
     * `/en/p/tote-bag` when the route is localised (LocalisedRoutes),
     * else the route as the framework would.
     *
     * @param int|string ...$params
     *
     * @return false|string
     */
    function route_to(string $method, ...$params)
    {
        $routes  = service('routes');
        $request = service('request');
        $locale  = method_exists($request, 'getLocale') ? $request->getLocale() : ShopLocales::default();

        if ($locale !== ShopLocales::default() && ! str_contains($method, ':')) {
            $localised = $routes->reverseRoute(ShopLocales::routeName($locale, $method), ...$params);

            if ($localised !== false) {
                return $localised;
            }
        }

        return $routes->reverseRoute($method, ...$params);
    }
}
