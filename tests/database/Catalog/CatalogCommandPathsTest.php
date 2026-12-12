<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\Test\StreamFilterTrait;
use FilesystemIterator;
use IgniterShop\Testing\DatabaseTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * catalog:import and catalog:export take a relative path from the project
 * root, not from the directory spark changed into (public/).
 *
 * @internal
 */
final class CatalogCommandPathsTest extends DatabaseTestCase
{
    use StreamFilterTrait;

    private string $relative;
    private string $absolute;
    private string $cwd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->relative = 'build/command-paths-' . bin2hex(random_bytes(4));
        $this->absolute = ROOTPATH . $this->relative;
        $this->cwd      = (string) getcwd();
        mkdir($this->absolute, 0o755, true);
        chdir(sys_get_temp_dir());
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);

        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->absolute, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($this->absolute);

        parent::tearDown();
    }

    public function testImportReadsARelativeFileFromTheProjectRoot(): void
    {
        file_put_contents($this->absolute . '/shop.json', json_encode([
            'categories' => [['key' => 'tea', 'name' => [config('App')->defaultLocale => 'Tea']]],
        ], JSON_THROW_ON_ERROR));

        command('catalog:import ' . $this->relative . '/shop.json --no-settings');

        $this->assertStringNotContainsString(lang('Catalog.import.noFile', [$this->relative . '/shop.json']), $this->getStreamFilterBuffer());
        $this->seeInDatabase('category_translations', ['name' => 'Tea']);
    }

    public function testImportStillAnswersForAMissingFile(): void
    {
        command('catalog:import ' . $this->relative . '/missing.json');

        $this->assertStringContainsString(lang('Catalog.import.noFile', [$this->absolute . '/missing.json']), $this->getStreamFilterBuffer());
    }

    public function testExportWritesARelativeDirectoryUnderTheProjectRoot(): void
    {
        command('catalog:export ' . $this->relative . '/out --no-settings');

        $this->assertFileExists($this->absolute . '/out/catalog.json');
        $this->assertFileDoesNotExist(sys_get_temp_dir() . '/' . $this->relative . '/out/catalog.json');
    }

    public function testAnAbsolutePathIsLeftAlone(): void
    {
        command('catalog:export ' . $this->absolute . ' --no-settings');

        $this->assertFileExists($this->absolute . '/catalog.json');
    }

    public function testImportTakesARelativeImagesDirectory(): void
    {
        mkdir($this->absolute . '/pictures');
        $image = imagecreatetruecolor(40, 40);
        imagepng($image, $this->absolute . '/pictures/tea.png');

        file_put_contents($this->absolute . '/shop.json', json_encode([
            'categories' => [['key' => 'tea', 'name' => [config('App')->defaultLocale => 'Tea'], 'image' => 'tea.png']],
        ], JSON_THROW_ON_ERROR));

        command('catalog:import ' . $this->relative . '/shop.json --images ' . $this->relative . '/pictures --no-settings');

        $path = $this->db->table('categories')->select('image_path')->get()->getRow('image_path');
        $this->assertNotSame('', (string) $path);
        $this->assertNotNull($path);
    }
}
