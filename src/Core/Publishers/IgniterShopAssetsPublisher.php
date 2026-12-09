<?php

declare(strict_types=1);

namespace IgniterShop\Core\Publishers;

use CodeIgniter\Publisher\Publisher;
use Override;

/**
 * The platform's own scripts and styles (htmx boost, Alpine components, the
 * viewer, the admin) and the IgniterShop logo and favicons
 * (brand/ignitershop) from the package's public/assets into the
 * installation's public/assets, where the bundles load them. `php spark
 * publish` (part of `composer assets`) copies them again after a change.
 *
 * While the installation has not built its storefront CSS yet
 * (vendor/bin/tailwind), the neutral one the package ships
 * (resources/dist/shop.css) takes its place, so the storefront renders
 * right after installing. An installation's own build is never replaced.
 *
 * @internal
 */
final class IgniterShopAssetsPublisher extends Publisher
{
    /**
     * The prebuilt neutral storefront CSS (resources/css/fallback.css).
     */
    public const string FALLBACK_CSS = __DIR__ . '/../../../resources/dist/shop.css';

    protected $source      = __DIR__ . '/../../../public/assets';
    protected $destination = FCPATH . 'assets';

    #[Override]
    public function publish(): bool
    {
        $published = $this
            ->addPath('js')
            ->addPath('css')
            // A folder of its own: assets/brand is the installation's
            ->addPath('brand/ignitershop')
            ->merge(true);

        $shopCss = $this->destination . 'css/shop.css';

        if (! is_file($shopCss)) {
            $published = copy(self::FALLBACK_CSS, $shopCss) && $published;
        }

        return $published;
    }
}
