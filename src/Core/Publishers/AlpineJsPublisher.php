<?php

declare(strict_types=1);

namespace IgniterShop\Core\Publishers;

use IgniterShop\Core\Libraries\FrontendPublisher;
use Override;

/**
 * @internal
 */
final class AlpineJsPublisher extends FrontendPublisher
{
    protected string $sourceRoot = self::BUNDLED;
    protected string $vendorPath = 'alpinejs';
    protected string $publicPath = 'alpinejs';

    #[Override]
    public function publish(): bool
    {
        return $this
            ->addPath('cdn.min.js')
            ->copy(true);
    }
}
