<?php

declare(strict_types=1);

namespace IgniterShop\Core\Publishers;

use IgniterShop\Core\Libraries\FrontendPublisher;
use Override;

/**
 * Tabler's flags (SVG), used on the storefront: country flags in the address forms.
 *
 * @internal
 */
final class TablerFlagsPublisher extends FrontendPublisher
{
    protected string $sourceRoot = self::BUNDLED;
    protected string $vendorPath = 'tabler/img/flags';
    protected string $publicPath = 'tabler/flags';

    #[Override]
    public function publish(): bool
    {
        return $this
            ->addPath('/', false)
            ->retainPattern('*.svg')
            ->copy(true);
    }
}
