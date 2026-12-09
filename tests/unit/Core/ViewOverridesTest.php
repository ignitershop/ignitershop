<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use Config\View as ViewConfig;
use IgniterShop\Core\Libraries\View;
use Michalsn\CodeIgniterHtmx\View\View as HtmxView;

/**
 * @internal
 */
final class ViewOverridesTest extends CIUnitTestCase
{
    private const VIEWS = 'Tests\Support\Core\Views\\';

    public function testKeepsTheHtmxRenderer(): void
    {
        $this->assertInstanceOf(HtmxView::class, $this->view());
    }

    public function testRendersTheInstallationsFileForANamespacedView(): void
    {
        $this->assertSame('[replacement Ada]', $this->render(self::VIEWS . 'original'));
    }

    public function testRendersThePlatformsViewWithoutAnOverride(): void
    {
        $this->assertSame('[untouched Ada]', $this->render(self::VIEWS . 'untouched'));
    }

    public function testAnOverrideAppliesToIncludesAndLayouts(): void
    {
        $this->assertSame('<shop-layout>[replacement Ada]</shop-layout>', $this->render(self::VIEWS . 'page'));
    }

    public function testAnEmptyFolderTurnsOverridesOff(): void
    {
        $config                     = config(ViewConfig::class);
        $config->appOverridesFolder = '';

        $this->assertSame('<layout>[original Ada]</layout>', $this->render(self::VIEWS . 'page', $config));
    }

    public function testFindsTheOverrideWithALeadingSlashOrAnExtension(): void
    {
        $view = $this->view();

        $this->assertSame('overrides/Tests/Support/Core/Views/original', $view->overridden('\\' . self::VIEWS . 'original'));
        $this->assertSame('overrides/Tests/Support/Core/Views/original.php', $view->overridden(self::VIEWS . 'original.php'));
        $this->assertSame('page', $view->overridden('page'));
    }

    private function view(?ViewConfig $config = null): View
    {
        $config ??= clone config(ViewConfig::class);
        $config->appOverridesFolder = $config->appOverridesFolder === '' ? '' : 'overrides';

        return new View($config, SUPPORTPATH . 'Core/Views/app/', service('locator'), false);
    }

    private function render(string $name, ?ViewConfig $config = null): string
    {
        return str_replace("\n", '', $this->view($config)->setData(['name' => 'Ada'])->render($name, null, false));
    }
}
