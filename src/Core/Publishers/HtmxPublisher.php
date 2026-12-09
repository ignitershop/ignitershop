<?php

declare(strict_types=1);

namespace IgniterShop\Core\Publishers;

use IgniterShop\Core\Libraries\FrontendPublisher;
use Override;

/**
 * @internal
 */
final class HtmxPublisher extends FrontendPublisher
{
    protected string $sourceRoot = self::BUNDLED;
    protected string $vendorPath = 'htmx';
    protected string $publicPath = 'htmx';

    #[Override]
    public function publish(): bool
    {
        return $this
            ->addPath('htmx.min.js')
            ->copy(true);
    }
}
