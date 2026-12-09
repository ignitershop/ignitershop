<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Libraries\FrontendPublisher;
use IgniterShop\Core\Publishers\IgniterShopAssetsPublisher;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The front-end files the package ships (resources/libraries, resources/dist),
 * so an installation needs no npm-asset repositories and its storefront
 * renders before its first Tailwind build.
 *
 * @internal
 */
final class BundledAssetsTest extends CIUnitTestCase
{
    private string $publicDir = '';

    protected function tearDown(): void
    {
        if ($this->publicDir !== '' && is_dir($this->publicDir)) {
            helper('filesystem');
            delete_files($this->publicDir, true);
            rmdir($this->publicDir);
        }

        parent::tearDown();
    }

    public function testTheLibrariesTheBundlesLoadAreShipped(): void
    {
        foreach ([
            'htmx/htmx.min.js',
            'alpinejs/cdn.min.js',
            'alpinejs-sort/cdn.min.js',
            'tabler/css/tabler.min.css',
            'tabler/css/tabler-themes.min.css',
            'tabler/css/tabler-vendors.min.css',
            'tabler/js/tabler.min.js',
            'tabler/js/tabler-theme.min.js',
            'tabler/img/flags/sk.svg',
            'tabler/img/payments/visa.svg',
            'inter/inter-latin-wght-normal.woff2',
            'inter/inter-latin-ext-wght-normal.woff2',
        ] as $file) {
            $this->assertFileExists(FrontendPublisher::BUNDLED . '/' . $file);
        }

        foreach (['htmx', 'alpinejs', 'alpinejs-sort', 'tabler', 'tabler-icons', 'inter'] as $library) {
            $this->assertFileExists(FrontendPublisher::BUNDLED . '/' . $library . '/LICENSE', $library);
        }
    }

    public function testEveryIconThePlatformNamesIsShipped(): void
    {
        $missing = [];

        foreach ($this->iconNames() as $name => $file) {
            if (! is_file(FrontendPublisher::BUNDLED . '/tabler-icons/outline/' . $name . '.svg')) {
                $missing[] = $name . ' (' . $file . ')';
            }
        }

        $this->assertSame([], $missing, 'Run bin/update-vendor-assets to ship these icons.');
    }

    public function testTheIconHelperFindsAShippedIcon(): void
    {
        $this->assertStringStartsWith('<svg class="icon x" aria-hidden="true"', icon('shopping-cart', 'x'));
        $this->assertSame('', icon('no-such-icon'));
        $this->assertSame('', icon('../etc/passwd'));
    }

    public function testTheFallbackStorefrontCssIsBuilt(): void
    {
        $css = (string) file_get_contents(IgniterShopAssetsPublisher::FALLBACK_CSS);

        $this->assertGreaterThan(20_000, strlen($css), 'Rebuild it: composer css:fallback in the package.');

        foreach (['.container-shop', '.btn', '.alert', '.field-input', '--color-canvas'] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }

    public function testTheFallbackCssOnlyFillsAMissingBuild(): void
    {
        $this->publicDir = WRITEPATH . 'bundled-assets-test/';
        mkdir($this->publicDir . 'css', 0o775, true);

        (new IgniterShopAssetsPublisher(null, $this->publicDir))->publish();

        $this->assertFileEquals(IgniterShopAssetsPublisher::FALLBACK_CSS, $this->publicDir . 'css/shop.css');

        file_put_contents($this->publicDir . 'css/shop.css', '/* the installation build */');

        (new IgniterShopAssetsPublisher(null, $this->publicDir))->publish();

        $this->assertStringEqualsFile($this->publicDir . 'css/shop.css', '/* the installation build */');
    }

    /**
     * Icon names written literally in the package: icon('name') and
     * 'icon' => 'name', by name with the file naming them.
     *
     * @return array<string, string>
     */
    private function iconNames(): array
    {
        $src   = dirname(FrontendPublisher::BUNDLED, 2) . '/src';
        $names = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $code = (string) file_get_contents($file->getPathname());

            preg_match_all("/\\bicon\\(\\s*'([a-z0-9-]+)'|'icon'\\s*=>\\s*'([a-z0-9-]+)'|\\bicon:\\s*'([a-z0-9-]+)'/", $code, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $name = implode('', array_slice($match, 1));

                // The helper's own docblock example
                if ($name !== 'name') {
                    $names[$name] = substr($file->getPathname(), strlen($src) + 1);
                }
            }
        }

        $this->assertGreaterThan(50, count($names));

        return $names;
    }
}
