<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Images;
use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\ImageProcessor;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Reviews\Config\ReviewPhotos;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Catalog\RecordingImageHandler;

/**
 * GD never holds two full-size copies of an upload: renditions are resized
 * before they are flattened, and an original with a size limit is scaled
 * down before it is turned upright.
 *
 * @internal
 */
final class ImageProcessorTest extends CIUnitTestCase
{
    private ImageFixtures $images;
    private string $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->images = new ImageFixtures();

        $this->handler                        = config(Images::class)->handlers['gd'];
        config(Images::class)->handlers['gd'] = RecordingImageHandler::class;
        RecordingImageHandler::reset();
    }

    protected function tearDown(): void
    {
        config(Images::class)->handlers['gd'] = $this->handler;
        $this->images->cleanUp();

        parent::tearDown();
    }

    public function testRenditionsAreResizedBeforeTheyAreFlattened(): void
    {
        $config         = $this->images->config();
        $config->widths = [320, 640];

        $stored = (new ImageProcessor($config))->store($this->images->png(1600, 800));

        $this->assertSame([1600, 800], [$stored['width'], $stored['height']]);
        $this->assertContains('flatten', array_column(RecordingImageHandler::$steps, 'step'));
        $this->assertSame(640, RecordingImageHandler::largestSide());

        $renditions = new ImageRenditions($config);

        foreach ([320, 640] as $width) {
            $file = $renditions->publicFile($stored['path'], $width, 'jpg');
            $info = getimagesize($file);
            $this->assertIsArray($info);
            $this->assertSame([$width, intdiv($width, 2)], [$info[0], $info[1]]);

            // The transparent left half is on white, not black.
            $jpeg = imagecreatefromjpeg($file);
            $this->assertNotFalse($jpeg);
            $this->assertGreaterThan(240, ((int) imagecolorat($jpeg, 10, intdiv($width, 4)) >> 16) & 0xFF);
        }
    }

    public function testAnOriginalWithASizeLimitIsScaledDownBeforeItIsTurnedUpright(): void
    {
        $config                  = $this->images->config();
        $config->originalMaxSide = 300;
        $config->widths          = [100];

        $stored = (new ImageProcessor($config))->store($this->images->jpegWithExif(600, 400, 6, 'SecretCamera'));

        // Orientation 6: the 600 x 400 file is a portrait, kept at most 300 px.
        $this->assertSame([200, 300], [$stored['width'], $stored['height']]);
        $this->assertSame(['rotate'], array_column(RecordingImageHandler::$steps, 'step'));
        $this->assertLessThanOrEqual(300, RecordingImageHandler::largestSide());

        $original = (new ImageProcessor($config))->originalOf($stored['path']);
        $this->assertNotNull($original);
        $this->assertStringNotContainsString('SecretCamera', (string) file_get_contents($original));

        $jpeg = imagecreatefromjpeg($original);
        $this->assertNotFalse($jpeg);
        // The blue top-left corner of the file is the top right once upright.
        $this->assertGreaterThan(120, (int) imagecolorat($jpeg, 190, 20) & 0xFF);
        $this->assertLessThan(100, (int) imagecolorat($jpeg, 20, 20) & 0xFF);
    }

    public function testProductOriginalsKeepTheirSize(): void
    {
        $this->assertSame(0, (new ProductImages())->originalMaxSide);

        $stored = (new ImageProcessor($this->images->config()))->store($this->images->jpeg(1500, 1000));

        $this->assertSame([1500, 1000], [$stored['width'], $stored['height']]);
    }

    public function testReviewPhotosHaveAPixelBudget(): void
    {
        $config = new ReviewPhotos();

        $this->assertLessThanOrEqual(24_000_000, $config->maxPixels);
        $this->assertGreaterThan(0, $config->originalMaxSide);

        $config->originalsPath = $this->images->root() . 'originals/';
        $config->publicPath    = $this->images->root() . 'public/';

        try {
            // 6000 x 4100 = 24.6 MP, within the 8000 px side limit.
            (new ImageProcessor($config))->store($this->images->pngClaiming(6000, 4100));
            $this->fail('Expected the photo to be refused');
        } catch (CatalogValidationException $e) {
            $this->assertSame(['images' => lang('Catalog.images.errors.dimensions', [8000, 24])], $e->getErrors());
        }

        $this->assertSame([], RecordingImageHandler::$steps);
        $this->assertSame([], $this->images->storedFiles());
    }
}
