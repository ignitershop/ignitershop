<?php

declare(strict_types=1);

namespace IgniterShop\Core\Publishers;

use IgniterShop\Core\Libraries\FrontendPublisher;
use Override;

/**
 * Inter, the typeface of the IgniterShop design (admin and the default
 * storefront theme): the variable font (weights 100–900 in one file), latin
 * and latin-ext subsets only, which cover the European languages
 * (SIL OFL 1.1). The admin's admin.css and the storefront core
 * (storefront.css) declare the font faces.
 *
 * @internal
 */
final class InterFontPublisher extends FrontendPublisher
{
    protected string $sourceRoot = self::BUNDLED;
    protected string $vendorPath = 'inter';
    protected string $publicPath = 'fonts/inter';

    #[Override]
    public function publish(): bool
    {
        return $this
            ->addPaths([
                'inter-latin-wght-normal.woff2',
                'inter-latin-ext-wght-normal.woff2',
            ])
            ->copy(true);
    }
}
