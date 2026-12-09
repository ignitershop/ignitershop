<?php

declare(strict_types=1);

namespace IgniterShop\Core\Bundles;

use Override;
use Tatter\Assets\Asset;

/**
 * Storefront: Tailwind build (vendor/bin/tailwind, or the package's
 * prebuilt neutral CSS until the installation builds its own) plus htmx
 * and Alpine.
 *
 * @internal
 */
final class ShopBundle extends FrontendBundle
{
    protected array $bundles = [
        HtmxBundle::class,
        // Before Alpine: its components register on alpine:init.
        ShopScriptsBundle::class,
        AlpineJsBundle::class,
    ];

    #[Override]
    protected function define(): void
    {
        $this->add(Asset::createFromPath('css/shop.css'));
        $this->add(Asset::createFromPath('css/lightbox.css'));
    }
}
