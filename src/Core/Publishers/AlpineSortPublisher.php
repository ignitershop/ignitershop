<?php

declare(strict_types=1);

namespace IgniterShop\Core\Publishers;

use IgniterShop\Core\Libraries\FrontendPublisher;
use Override;

/**
 * Alpine's sort plugin (x-sort, built on SortableJS).
 *
 * @internal
 */
final class AlpineSortPublisher extends FrontendPublisher
{
    protected string $sourceRoot = self::BUNDLED;
    protected string $vendorPath = 'alpinejs-sort';
    protected string $publicPath = 'alpinejs-sort';

    #[Override]
    public function publish(): bool
    {
        return $this
            ->addPath('cdn.min.js')
            ->copy(true);
    }
}
