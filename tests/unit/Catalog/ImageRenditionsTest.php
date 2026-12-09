<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Libraries\ImageRenditions;

/**
 * @internal
 */
final class ImageRenditionsTest extends CIUnitTestCase
{
    public function testWidthsNeverUpscale(): void
    {
        $renditions = new ImageRenditions(new ProductImages());

        $this->assertSame([320, 640, 1280], $renditions->widths(4000));
        $this->assertSame([320, 640, 1280], $renditions->widths(1280));
        $this->assertSame([320, 640, 900], $renditions->widths(900));
        $this->assertSame([320, 500], $renditions->widths(500));
        $this->assertSame([200], $renditions->widths(200));
        $this->assertSame([], $renditions->widths(0));
    }

    public function testHeightKeepsTheAspectRatio(): void
    {
        $this->assertSame(800, ImageRenditions::heightFor(1280, 1600, 1000));
        $this->assertSame(200, ImageRenditions::heightFor(320, 320, 200));
        $this->assertSame(1, ImageRenditions::heightFor(320, 4000, 1));
        $this->assertSame(0, ImageRenditions::heightFor(320, 0, 100));
    }

    public function testFilesAndUrls(): void
    {
        $config             = new ProductImages();
        $config->publicPath = '/srv/public/media/products/';
        $renditions         = new ImageRenditions($config);

        $this->assertSame('ab/abc-640.webp', ImageRenditions::file('ab/abc', 640, ImageRenditions::WEBP));
        $this->assertSame('/srv/public/media/products/ab/abc-320.jpg', $renditions->publicFile('ab/abc', 320, ImageRenditions::JPEG));
        $this->assertSame(base_url('media/products/ab/abc-320.jpg'), $renditions->url('ab/abc', 320, ImageRenditions::JPEG));
        $this->assertSame(
            base_url('media/products/ab/abc-320.jpg') . ' 320w, ' . base_url('media/products/ab/abc-400.jpg') . ' 400w',
            $renditions->srcset('ab/abc', 400, ImageRenditions::JPEG),
        );
        $this->assertCount(4, $renditions->publicFiles('ab/abc', 400));
    }
}
