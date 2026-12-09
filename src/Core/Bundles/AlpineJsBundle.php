<?php

declare(strict_types=1);

namespace IgniterShop\Core\Bundles;

use Override;

/**
 * @internal
 */
final class AlpineJsBundle extends FrontendBundle
{
    #[Override]
    protected function define(): void
    {
        $this
            ->addPath('alpinejs/cdn.min.js');
    }
}
