<?php

declare(strict_types=1);

namespace IgniterShop\Core\Bundles;

use Override;
use Tatter\Assets\Asset;

/**
 * htmx plus its indicator styles. The layouts set
 * `includeIndicatorStyles: false` (htmx-config meta tag), because the
 * inline <style> htmx would inject is blocked by the CSP.
 *
 * @internal
 */
final class HtmxBundle extends FrontendBundle
{
    #[Override]
    protected function define(): void
    {
        $this
            ->add(Asset::createFromPath('css/htmx.css'))
            ->addPath('htmx/htmx.min.js')
            // Full page load when a boosted request ends in an error page
            ->add(Asset::createFromPath('js/htmx-boost.js'));
    }
}
