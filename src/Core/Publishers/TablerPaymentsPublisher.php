<?php

declare(strict_types=1);

namespace IgniterShop\Core\Publishers;

use IgniterShop\Core\Libraries\FrontendPublisher;
use Override;

/**
 * Tabler's payments (SVG), used on the storefront: card and wallet logos of the payment methods.
 *
 * @internal
 */
final class TablerPaymentsPublisher extends FrontendPublisher
{
    protected string $sourceRoot = self::BUNDLED;
    protected string $vendorPath = 'tabler/img/payments';
    protected string $publicPath = 'tabler/payments';

    #[Override]
    public function publish(): bool
    {
        return $this
            ->addPath('/', false)
            ->retainPattern('*.svg')
            ->copy(true);
    }
}
