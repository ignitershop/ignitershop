<?php

declare(strict_types=1);

namespace IgniterShop\Core\Bundles;

use IgniterShop\Core\Config\ShopLayout;
use IgniterShop\Core\Contracts\ShopScriptProviderInterface;
use IgniterShop\Core\Libraries\OrderedList;
use Override;
use Tatter\Assets\Asset;

/**
 * The storefront's own Alpine components (public/assets/js). They register
 * on `alpine:init`, so ShopBundle loads them before Alpine itself. Scripts
 * of the domains' providers (ShopLayout::$scriptProviders) follow them.
 *
 * @internal
 */
final class ShopScriptsBundle extends FrontendBundle
{
    #[Override]
    protected function define(): void
    {
        // First: Consent Mode defaults must be set before any tag loads
        $this->add(Asset::createFromPath('js/consent.js'));
        $this->add(Asset::createFromPath('js/shop-ui.js'));
        $this->add(Asset::createFromPath('js/lightbox.js'));
        $this->add(Asset::createFromPath('js/product-gallery.js'));
        $this->add(Asset::createFromPath('js/variant-picker.js'));
        $this->add(Asset::createFromPath('js/product-tiers.js'));

        // Scripts of the domains, e.g. the carriers' pickup point pickers
        // (checkout); a missing file or a path outside public/assets is
        // logged instead of breaking every shop page.
        foreach ($this->providedScripts() as $script) {
            if (preg_match('~\A[a-z0-9_/.-]+\.js\z~', $script) !== 1 || str_contains($script, '..') || ! is_file(Asset::config()->directory . $script)) {
                log_message('error', 'Storefront script {script} is missing.', ['script' => $script]);

                continue;
            }

            $this->add(Asset::createFromPath($script));
        }
    }

    /**
     * Paths of the registered script providers, in provider order, each
     * once.
     *
     * @return list<string>
     */
    private function providedScripts(): array
    {
        $scripts = [];

        foreach (OrderedList::classes(config(ShopLayout::class)->scriptProviders) as $class) {
            $provider = class_exists($class) ? new $class() : null;

            if ($provider instanceof ShopScriptProviderInterface) {
                array_push($scripts, ...$provider->scripts());
            }
        }

        return array_values(array_unique($scripts));
    }
}
