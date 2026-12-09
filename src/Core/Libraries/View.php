<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use Michalsn\CodeIgniterHtmx\View\View as HtmxView;
use Override;

/**
 * The renderer with CodeIgniter's view overrides: an installation replaces a
 * namespaced view by putting a file of the same path under
 * app/Views/{appOverridesFolder}/ (Config\View, 'overrides' by default), e.g.
 * app/Views/overrides/IgniterShop/Orders/Views/Email/confirmation.php.
 *
 * The framework's own View does this since CodeIgniter 4.7, but the renderer
 * of michalsn/codeigniter-htmx 2.x (fragments) predates it. This class adds
 * the same lookup on top of it, and it applies to `view()`,
 * `$this->include()` and `$this->extend()` alike. An installation turns it on
 * in its app/Config/Services.php (see docs/themes.md, "Overriding a view").
 */
class View extends HtmxView
{
    /**
     * @param array<string, mixed>|null $options
     */
    #[Override]
    public function render(string $view, ?array $options = null, ?bool $saveData = null): string
    {
        return parent::render($this->overridden($view), $options, $saveData);
    }

    /**
     * The installation's file for a namespaced view, as a path relative to
     * the view directory, or the view itself when there is none.
     */
    public function overridden(string $view): string
    {
        if (! str_contains($view, '\\')) {
            return $view;
        }

        $folder = trim($this->config->appOverridesFolder ?? 'overrides', '\\/'); // @phpstan-ignore nullCoalesce.property (older Config\View files lack it)

        if ($folder === '') {
            return $view;
        }

        $path = $folder . '/' . str_replace('\\', '/', ltrim($view, '\\'));
        $file = pathinfo($path, PATHINFO_EXTENSION) === '' ? $path . '.php' : $path;

        return is_file($this->viewPath . $file) ? $path : $view;
    }
}
