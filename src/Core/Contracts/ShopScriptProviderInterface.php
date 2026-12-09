<?php

declare(strict_types=1);

namespace IgniterShop\Core\Contracts;

/**
 * Adds scripts to every storefront page, after the platform's own (see
 * IgniterShop\Core\Bundles\ShopScriptsBundle), e.g. a carrier's pickup
 * point picker. Registered in
 * `IgniterShop\Core\Config\ShopLayout::$scriptProviders` from a domain's
 * Registrar.
 */
interface ShopScriptProviderInterface
{
    /**
     * Paths under public/assets, e.g. `js/pickup-picker.js`. A missing
     * file is logged and left out.
     *
     * @return list<string>
     */
    public function scripts(): array;
}
