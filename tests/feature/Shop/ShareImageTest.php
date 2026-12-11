<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;

/**
 * The shop's default share image (Shop.shareImage) in the head of pages that
 * have no picture of their own.
 *
 * @internal
 */
final class ShareImageTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    private const string PATH = 'media/site/share-image-test.png';

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        if (is_file(FCPATH . self::PATH)) {
            unlink(FCPATH . self::PATH);
        }

        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testWithoutASettingPagesSendNoPictureAsToday(): void
    {
        $body = (string) $this->get('/')->response()->getBody();

        $this->assertStringNotContainsString('og:image', $body);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary">', $body);
    }

    public function testThePictureIsAnAbsoluteUrlWithItsSizeOnPagesWithoutOwnPicture(): void
    {
        $this->placePicture(1200, 630);
        setting('Shop.shareImage', self::PATH);
        setting('Shop.name', 'Dielna');

        $home = (string) $this->get('/')->response()->getBody();
        $url  = base_url(self::PATH);

        $this->assertStringStartsWith('http', $url);
        $this->assertStringContainsString('<meta property="og:image" content="' . $url . '">', $home);
        $this->assertStringContainsString('<meta property="og:image:width" content="1200">', $home);
        $this->assertStringContainsString('<meta property="og:image:height" content="630">', $home);
        $this->assertStringContainsString('<meta property="og:image:alt" content="Dielna">', $home);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $home);
        $this->assertStringContainsString('<meta name="twitter:image" content="' . $url . '">', $home);
        $this->assertStringNotContainsString('content="summary"', $home);

        $search = (string) $this->get('search')->response()->getBody();
        $this->assertStringContainsString('<meta property="og:image" content="' . $url . '">', $search);
    }

    public function testACmsPageGetsTheDefaultPictureToo(): void
    {
        $this->placePicture(1200, 630);
        setting('Shop.shareImage', self::PATH);
        (new PageService())->create(['is_published' => true], [
            Locales::default() => ['title' => 'Doprava', 'body' => 'Doručujeme.', 'meta_description' => ''],
        ]);

        $body = (string) $this->get('page/doprava')->response()->getBody();

        $this->assertStringContainsString('<meta property="og:image" content="' . base_url(self::PATH) . '">', $body);
    }

    public function testAMissingFileSendsNoPicture(): void
    {
        setting('Shop.shareImage', self::PATH);

        $this->assertStringNotContainsString('og:image', (string) $this->get('/')->response()->getBody());
    }

    private function placePicture(int $width, int $height): void
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);

        if (! is_dir(dirname(FCPATH . self::PATH))) {
            mkdir(dirname(FCPATH . self::PATH), 0o775, true);
        }

        imagepng($image, FCPATH . self::PATH);
    }
}
