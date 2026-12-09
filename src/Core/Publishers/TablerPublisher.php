<?php

declare(strict_types=1);

namespace IgniterShop\Core\Publishers;

use IgniterShop\Core\Libraries\FrontendPublisher;
use Override;

/**
 * @internal
 */
final class TablerPublisher extends FrontendPublisher
{
    protected string $sourceRoot = self::BUNDLED;
    protected string $vendorPath = 'tabler';
    protected string $publicPath = 'tabler';

    #[Override]
    public function publish(): bool
    {
        return $this
            ->addPath('css/tabler.min.css')
            // The base colour themes (data-bs-theme-base="gray" on <html>)
            ->addPath('css/tabler-themes.min.css')
            ->addPath('css/tabler-vendors.min.css')
            ->addPath('js/tabler.min.js')
            // Applies the saved colour mode and folded sidebar before the first paint
            ->addPath('js/tabler-theme.min.js')
            ->copy(true);
    }
}
