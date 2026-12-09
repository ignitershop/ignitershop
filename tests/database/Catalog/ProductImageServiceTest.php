<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Catalog\Services\ProductImageService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\ImageFixtures;

/**
 * @internal
 */
final class ProductImageServiceTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private ImageFixtures $fixtures;
    private ProductImages $config;
    private ProductImageService $images;
    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = new ImageFixtures();
        $this->config   = $this->fixtures->config();
        $this->images   = new ProductImageService($this->config);

        $taxClassId      = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $this->productId = (new ProductService())->create(
            ['tax_class_id' => $taxClassId],
            [Locales::default() => ['name' => 'Ceramic mug']],
            ['sku' => 'MUG-1', 'price_gross' => 2490],
        );
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();

        parent::tearDown();
    }

    public function testValidJpegIsStoredWithRenditions(): void
    {
        $image = $this->images->upload($this->productId, $this->fixtures->jpeg(1600, 1000), null, '  Mug  from above ');

        $this->assertSame(1600, $image->width);
        $this->assertSame(1000, $image->height);
        $this->assertSame('Mug from above', $image->alt);
        $this->assertSame(0, $image->position);
        $this->assertMatchesRegularExpression('#\A([0-9a-f]{2})/\1[0-9a-f]{30}\z#', $image->path);
        $this->seeInDatabase('product_images', ['id' => $image->id, 'product_id' => $this->productId, 'path' => $image->path]);

        $renditions = new ImageRenditions($this->config);
        $formats    = ProductImageService::supportsWebp() ? ['jpg', 'webp'] : ['jpg'];
        $this->assertSame(ProductImageService::supportsWebp(), $image->has_webp);

        foreach ([320, 640, 1280] as $width) {
            foreach ($formats as $format) {
                $file = $renditions->publicFile($image->path, $width, $format);
                $this->assertFileExists($file);

                $size = getimagesize($file);
                $this->assertIsArray($size);
                $this->assertSame($width, $size[0]);
                $this->assertSame((int) round(1000 * $width / 1600), $size[1]);
                $this->assertSame($format === 'jpg' ? 'image/jpeg' : 'image/webp', $size['mime']);
            }
        }

        $this->assertFileExists($this->config->originalsPath . $image->path . '.jpg');
        // The original is outside the public directory.
        $this->assertStringNotContainsString('/public/', $this->config->originalsPath);
    }

    public function testNextImageGoesLast(): void
    {
        $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300, 'a.jpg'));
        $second = $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300, 'b.jpg'));

        $this->assertSame(1, $second->position);
    }

    public function testSmallImageIsNotUpscaled(): void
    {
        $image = $this->images->upload($this->productId, $this->fixtures->png(500, 250));

        $renditions = new ImageRenditions($this->config);
        $this->assertSame([320, 500], $renditions->widths($image->width));
        $this->assertFileExists($renditions->publicFile($image->path, 500, 'jpg'));
        $this->assertFileDoesNotExist($renditions->publicFile($image->path, 640, 'jpg'));
        $this->assertFileExists($this->config->originalsPath . $image->path . '.png');
    }

    public function testTransparentPngBecomesWhiteInJpeg(): void
    {
        $image = $this->images->upload($this->productId, $this->fixtures->png(400, 200));
        $file  = (new ImageRenditions($this->config))->publicFile($image->path, 320, 'jpg');

        $jpeg = imagecreatefromjpeg($file);
        $this->assertNotFalse($jpeg);
        $rgb = imagecolorat($jpeg, 10, 100);
        // The transparent left half is white, not black.
        $this->assertGreaterThan(240, ($rgb >> 16) & 0xFF);
    }

    public function testPhpFileRenamedToJpgIsRejected(): void
    {
        $this->assertRefused('type', fn () => $this->images->upload($this->productId, $this->fixtures->phpRenamedAsJpeg()));

        $this->dontSeeInDatabase('product_images', ['product_id' => $this->productId]);
        $this->assertSame([], $this->fixtures->storedFiles());
    }

    public function testCodeAppendedToAnImageDoesNotSurviveReEncoding(): void
    {
        $image = $this->images->upload($this->productId, $this->fixtures->jpegWithPhpPayload());

        foreach ($this->images->filesOf($image) as $file) {
            if (is_file($file)) {
                $this->assertStringNotContainsString('<?php', (string) file_get_contents($file));
            }
        }

        foreach ($this->fixtures->storedFiles() as $file) {
            $this->assertMatchesRegularExpression('/\.(jpg|webp)\z/', $file);
        }
    }

    public function testOversizedFileIsRejected(): void
    {
        $this->config->maxBytes = 1024;
        $file                   = $this->fixtures->jpeg(1200, 900);
        $this->assertGreaterThan(1024, filesize($file));

        $this->assertRefused('tooLarge', fn () => $this->images->upload($this->productId, $file));
        $this->assertSame([], $this->fixtures->storedFiles());
    }

    public function testTooManyPixelsAreRejected(): void
    {
        $this->config->maxSide = 1000;

        $this->assertRefused('dimensions', fn () => $this->images->upload($this->productId, $this->fixtures->jpeg(1200, 300)));

        $this->config->maxSide   = 8000;
        $this->config->maxPixels = 100_000;

        $this->assertRefused('dimensions', fn () => $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300)));
    }

    public function testEmptyFileIsRejected(): void
    {
        $empty = $this->fixtures->root() . 'in/empty.jpg';
        touch($empty);

        $this->assertRefused('missing', fn () => $this->images->upload($this->productId, $empty));
    }

    public function testExifIsStrippedAndOrientationApplied(): void
    {
        $source = $this->fixtures->jpegWithExif(300, 200, 6, 'SecretCamera');
        $exif   = exif_read_data($source);
        $this->assertIsArray($exif);
        $this->assertSame('SecretCamera', $exif['Make'] ?? null);

        $image = $this->images->upload($this->productId, $source);

        // Orientation 6 is a portrait photo stored sideways: turned upright.
        $this->assertSame(200, $image->width);
        $this->assertSame(300, $image->height);

        foreach ($this->images->filesOf($image) as $file) {
            if (! is_file($file)) {
                continue;
            }

            $this->assertStringNotContainsString('SecretCamera', (string) file_get_contents($file), basename($file));
            $this->assertStringNotContainsString('Exif', (string) file_get_contents($file, false, null, 0, 64), basename($file));
        }
    }

    public function testVariantMustBelongToTheProduct(): void
    {
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $otherId    = (new ProductService())->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Iný']], ['sku' => 'INY-1', 'price_gross' => 100]);
        $foreign    = (int) $this->grabFromDatabase('product_variants', 'id', ['product_id' => $otherId]);
        $own        = (int) $this->grabFromDatabase('product_variants', 'id', ['product_id' => $this->productId]);

        $this->assertRefused('variant', fn () => $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300), $foreign));
        $this->assertSame([], $this->fixtures->storedFiles());

        $image = $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300), $own);
        $this->assertSame($own, $image->variant_id);
    }

    public function testUpdateSavesAltVariantAndOrder(): void
    {
        $first  = $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300, 'a.jpg'));
        $second = $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300, 'b.jpg'));
        $own    = (int) $this->grabFromDatabase('product_variants', 'id', ['product_id' => $this->productId]);

        $this->images->update($this->productId, [
            $first->id  => ['alt' => 'Prvý', 'variant_id' => null, 'position' => 5],
            $second->id => ['alt' => '', 'variant_id' => $own, 'position' => 1],
        ]);

        $this->seeInDatabase('product_images', ['id' => $first->id, 'alt' => 'Prvý', 'position' => 1]);
        $this->seeInDatabase('product_images', ['id' => $second->id, 'alt' => null, 'variant_id' => $own, 'position' => 0]);
    }

    public function testAnImageIsAPhotoUntilMarkedAsARendering(): void
    {
        $image = $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300));
        $this->seeInDatabase('product_images', ['id' => $image->id, 'kind' => 'photo']);

        $this->images->update($this->productId, [$image->id => ['kind' => 'render']]);
        $this->seeInDatabase('product_images', ['id' => $image->id, 'kind' => 'render']);

        // An unknown or empty kind keeps the stored one
        $this->images->update($this->productId, [$image->id => ['kind' => 'video']]);
        $this->images->update($this->productId, [$image->id => ['kind' => '', 'alt' => 'Render']]);
        $this->seeInDatabase('product_images', ['id' => $image->id, 'kind' => 'render', 'alt' => 'Render']);

        $this->images->update($this->productId, [$image->id => ['kind' => 'ai']]);
        $this->seeInDatabase('product_images', ['id' => $image->id, 'kind' => 'ai']);
    }

    public function testDeleteRemovesTheRowAndEveryFile(): void
    {
        $first  = $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300, 'a.jpg'));
        $second = $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300, 'b.jpg'));
        $files  = array_filter($this->images->filesOf($first), is_file(...));
        $this->assertNotSame([], $files);

        $this->images->delete($this->productId, $first->id);

        $this->dontSeeInDatabase('product_images', ['id' => $first->id]);
        $this->seeInDatabase('product_images', ['id' => $second->id, 'position' => 0]);

        foreach ($files as $file) {
            $this->assertFileDoesNotExist($file);
        }
    }

    public function testImageOfAnotherProductCannotBeDeleted(): void
    {
        $image = $this->images->upload($this->productId, $this->fixtures->jpeg(400, 300));

        $this->expectException(CatalogValidationException::class);

        $this->images->delete($this->productId + 1000, $image->id);
    }

    /**
     * @param callable(): mixed $upload
     */
    private function assertRefused(string $reason, callable $upload): void
    {
        $params = match ($reason) {
            'tooLarge'   => [number_format($this->config->maxBytes / 1024 / 1024, 0)],
            'dimensions' => [$this->config->maxSide, round($this->config->maxPixels / 1_000_000, 1)],
            default      => [],
        };

        try {
            $upload();
            $this->fail('The upload was accepted.');
        } catch (CatalogValidationException $e) {
            $this->assertSame(['images' => lang('Catalog.images.errors.' . $reason, $params)], $e->getErrors());
        }
    }
}
