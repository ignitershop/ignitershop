<?php

declare(strict_types=1);

namespace IgniterShop\Core\Bundles;

use Override;
use Tatter\Assets\Asset;

/**
 * The admin's own Alpine components (public/assets/js) and Alpine plugins
 * (sort). They register on `alpine:init`, so AdminBundle loads them before
 * Alpine itself. Every admin page loads them: a boosted navigation does not
 * run scripts, so a page cannot bring its own.
 *
 * @internal
 */
final class AdminScriptsBundle extends FrontendBundle
{
    #[Override]
    protected function define(): void
    {
        $this->addPath('alpinejs-sort/cdn.min.js');
        $this->add(Asset::createFromPath('js/lightbox.js'));
        $this->add(Asset::createFromPath('js/category-tree.js'));
        $this->add(Asset::createFromPath('js/translation-tabs.js'));
        $this->add(Asset::createFromPath('js/product-list.js'));
        $this->add(Asset::createFromPath('js/page-tabs.js'));
        $this->add(Asset::createFromPath('js/product-images.js'));
        $this->add(Asset::createFromPath('js/product-documents.js'));
        $this->add(Asset::createFromPath('js/tier-rows.js'));
        $this->add(Asset::createFromPath('js/image-field.js'));
        $this->add(Asset::createFromPath('js/content-rows.js'));
        $this->add(Asset::createFromPath('js/command-palette.js'));
        $this->add(Asset::createFromPath('js/copy-text.js'));
        $this->add(Asset::createFromPath('js/markdown-editor.js'));
        $this->add(Asset::createFromPath('js/order-list.js'));
        $this->add(Asset::createFromPath('js/select-all.js'));
        $this->add(Asset::createFromPath('js/discount-form.js'));
    }
}
