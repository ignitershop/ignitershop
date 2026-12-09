<?php

declare(strict_types=1);

namespace IgniterShop\Core\Bundles;

use Override;
use Tatter\Assets\Asset;

/**
 * Admin: Tabler, plus htmx and Alpine.
 *
 * @internal
 */
final class AdminBundle extends FrontendBundle
{
    protected array $bundles = [
        TablerBundle::class,
        HtmxBundle::class,
        // Before Alpine: its components register on alpine:init.
        AdminScriptsBundle::class,
        AlpineJsBundle::class,
    ];

    #[Override]
    protected function define(): void
    {
        // In <head>, so the saved colour mode and folded sidebar apply before the first paint
        $this->add(new Asset((string) Asset::createFromPath('vendor/tabler/tabler-theme.min.js'), true));
        $this->add(Asset::createFromPath('css/admin.css'));
        $this->add(Asset::createFromPath('css/admin-forms.css'));
        $this->add(Asset::createFromPath('css/admin-feedback.css'));
        $this->add(Asset::createFromPath('css/lightbox.css'));
        $this->add(Asset::createFromPath('js/admin.js'));
        $this->add(Asset::createFromPath('js/admin-feedback.js'));
    }
}
