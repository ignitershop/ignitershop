<?php

declare(strict_types=1);

namespace IgniterShop\Core\Bundles;

use Override;

/**
 * @internal
 */
final class TablerBundle extends FrontendBundle
{
    #[Override]
    protected function define(): void
    {
        $this
            ->addPath('tabler/tabler.min.css')
            ->addPath('tabler/tabler-themes.min.css')
            ->addPath('tabler/tabler-vendors.min.css')
            ->addPath('tabler/tabler.min.js');
    }
}
