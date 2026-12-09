<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\Config\Factories;
use IgniterShop\Catalog\Config\CategoryImages;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\ImageProcessor;
use IgniterShop\Catalog\Models\CategoryModel;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use Tests\Support\Catalog\ImageFixtures;

/**
 * @internal
 */
final class CategoryImageTest extends DatabaseTestCase
{
    private ImageFixtures $fixtures;
    private CategoryImages $config;
    private CategoryService $categories;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = new ImageFixtures();

        // The service reads the shared config: point it at a temporary folder
        $this->config                = new CategoryImages();
        $this->config->originalsPath = $this->fixtures->root() . 'originals/';
        $this->config->publicPath    = $this->fixtures->root() . 'public/';
        Factories::injectMock('config', CategoryImages::class, $this->config);

        $this->categories = new CategoryService();
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();
        Factories::reset('config');

        parent::tearDown();
    }

    public function testAnImageIsStoredWithItsRenditions(): void
    {
        $hats = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);

        $this->categories->setImage($hats, $this->fixtures->jpeg(1600, 900));

        $category = model(CategoryModel::class, false)->find($hats);
        $this->assertTrue($category->hasImage());
        $this->assertSame(1600, $category->image_width);
        $this->assertSame(900, $category->image_height);

        // The original outside the web root, and 320, 640 and 1200 wide renditions
        $this->assertFileExists($this->config->originalsPath . $category->image_path . '.jpg');

        foreach ([320, 640, 1200] as $width) {
            $this->assertFileExists($this->config->publicPath . $category->image_path . '-' . $width . '.jpg');
        }
    }

    public function testANewImageReplacesTheOldOneAndItsFiles(): void
    {
        $hats = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);
        $this->categories->setImage($hats, $this->fixtures->jpeg(800, 600, 'first.jpg'));
        $first = model(CategoryModel::class, false)->find($hats);

        $this->categories->setImage($hats, $this->fixtures->jpeg(1200, 800, 'second.jpg'));
        $second = model(CategoryModel::class, false)->find($hats);

        $this->assertNotSame($first->image_path, $second->image_path);

        foreach ($this->filesOf((string) $first->image_path, 800) as $file) {
            $this->assertFileDoesNotExist($file);
        }
    }

    public function testARefusedUploadKeepsTheCurrentImage(): void
    {
        $hats = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);
        $this->categories->setImage($hats, $this->fixtures->jpeg(800, 600));
        $before = model(CategoryModel::class, false)->find($hats);

        try {
            $this->categories->setImage($hats, $this->fixtures->phpRenamedAsJpeg());
            $this->fail('A PHP file was accepted as an image.');
        } catch (CatalogValidationException $e) {
            $this->assertSame(['image' => lang('Catalog.images.errors.type')], $e->getErrors());
        }

        $this->assertSame($before->image_path, model(CategoryModel::class, false)->find($hats)->image_path);
        $this->assertFileExists($this->config->publicPath . $before->image_path . '-800.jpg');
    }

    public function testRemovingTheImageOrTheCategoryDeletesTheFiles(): void
    {
        $hats  = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);
        $gifts = $this->categories->create([], [Locales::default() => ['name' => 'Darčeky']]);
        $this->categories->setImage($hats, $this->fixtures->jpeg(800, 600, 'hats.jpg'));
        $this->categories->setImage($gifts, $this->fixtures->jpeg(800, 600, 'gifts.jpg'));
        $hatsFiles  = $this->filesOf((string) model(CategoryModel::class, false)->find($hats)->image_path, 800);
        $giftsFiles = $this->filesOf((string) model(CategoryModel::class, false)->find($gifts)->image_path, 800);

        $this->categories->removeImage($hats);
        $this->categories->delete($gifts);

        $this->assertFalse(model(CategoryModel::class, false)->find($hats)->hasImage());
        $this->dontSeeInDatabase('categories', ['id' => $gifts]);

        foreach ([...$hatsFiles, ...$giftsFiles] as $file) {
            $this->assertFileDoesNotExist($file);
        }
    }

    public function testACategoryWithSubcategoriesIsNotDeleted(): void
    {
        $clothes = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $this->categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);

        $this->expectException(CatalogValidationException::class);
        $this->categories->delete($clothes);
    }

    /**
     * @return list<string>
     */
    private function filesOf(string $path, int $width): array
    {
        return array_values(array_filter(
            (new ImageProcessor($this->config))->filesOf($path, $width),
            static fn (string $file): bool => str_ends_with($file, '.jpg') || str_ends_with($file, '.webp') || str_ends_with($file, '.png'),
        ));
    }
}
