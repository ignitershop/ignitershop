<?php

declare(strict_types=1);

namespace Tests\Unit\Returns;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Images;
use IgniterShop\Inquiries\Config\Inquiries;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Exceptions\ReturnsException;
use IgniterShop\Returns\Libraries\ComplaintPhotos;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Catalog\RecordingImageHandler;

/**
 * Photos from the public complaint and inquiry forms: scaled down before
 * GD makes a second buffer, and refused above the pixel budget.
 *
 * @internal
 */
final class ComplaintPhotosTest extends CIUnitTestCase
{
    private ImageFixtures $images;
    private ReturnsConfig $config;
    private string $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->images            = new ImageFixtures();
        $this->config            = new ReturnsConfig();
        $this->config->photoPath = $this->images->root() . 'complaints/';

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

    public function testATransparentPngIsScaledDownBeforeItIsFlattened(): void
    {
        $this->config->photoStoredSide = 200;

        $file = $this->stored($this->images->png(1000, 500));

        $this->assertSame([200, 100], $this->dimensions($file));
        $this->assertSame(['flatten'], array_column(RecordingImageHandler::$steps, 'step'));
        $this->assertSame(200, RecordingImageHandler::largestSide());

        // The transparent left half is on white, not black.
        $this->assertGreaterThan(240, $this->red($file, 20, 50));
    }

    public function testAnExifRotatedPhotoIsTurnedUprightAfterScalingDown(): void
    {
        $this->config->photoStoredSide = 300;

        // Stored sideways (600 x 400), orientation 6: a 400 x 600 portrait.
        $file = $this->stored($this->images->jpegWithExif(600, 400, 6, 'SecretCamera'));

        $this->assertSame([200, 300], $this->dimensions($file));
        $this->assertSame(['rotate'], array_column(RecordingImageHandler::$steps, 'step'));
        $this->assertLessThanOrEqual(300, RecordingImageHandler::largestSide());

        // The blue top-left corner of the stored image is the top right once upright.
        $this->assertGreaterThan(120, $this->blue($file, 190, 20));
        $this->assertLessThan(100, $this->blue($file, 20, 20));
        $this->assertStringNotContainsString('SecretCamera', (string) file_get_contents($file));
    }

    public function testASmallPhotoKeepsItsSize(): void
    {
        $file = $this->stored($this->images->jpeg(400, 300));

        $this->assertSame([400, 300], $this->dimensions($file));
    }

    public function testThePublicFormsAcceptAtMost24Megapixels(): void
    {
        $this->assertLessThanOrEqual(24_000_000, (new ReturnsConfig())->photoMaxPixels);
        $this->assertLessThanOrEqual(24_000_000, (new Inquiries())->photoMaxPixels);
    }

    public function testAPhotoOverThePixelBudgetIsRefusedBeforeDecoding(): void
    {
        // 6000 x 4100 = 24.6 MP, within the 8000 px side limit.
        $file = $this->images->pngClaiming(6000, 4100);

        try {
            (new ComplaintPhotos($this->config))->store($file);
            $this->fail('Expected the photo to be refused');
        } catch (ReturnsException $e) {
            $this->assertSame(['photo' => lang('Returns.errors.photoDimensions', [8000, 24])], $e->getErrors());
        }

        $this->assertSame([], RecordingImageHandler::$steps);
        $this->assertDirectoryDoesNotExist($this->config->photoPath);
    }

    private function stored(string $source): string
    {
        $photos = new ComplaintPhotos($this->config);
        $file   = $photos->file($photos->store($source));
        $this->assertNotNull($file);

        return $file;
    }

    /**
     * @return array{int, int}
     */
    private function dimensions(string $file): array
    {
        $info = getimagesize($file);
        $this->assertIsArray($info);
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);

        return [$info[0], $info[1]];
    }

    private function red(string $file, int $x, int $y): int
    {
        return ($this->pixel($file, $x, $y) >> 16) & 0xFF;
    }

    private function blue(string $file, int $x, int $y): int
    {
        return $this->pixel($file, $x, $y) & 0xFF;
    }

    private function pixel(string $file, int $x, int $y): int
    {
        $image = imagecreatefromjpeg($file);
        $this->assertNotFalse($image);

        return (int) imagecolorat($image, $x, $y);
    }
}
