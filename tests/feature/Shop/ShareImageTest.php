<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Shop\Libraries\ShareImage;
use IgniterShop\Shop\Services\ShopSettings;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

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

    protected $seed = TaxRatesSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        ShareImage::forget();
    }

    protected function tearDown(): void
    {
        if (is_file(FCPATH . self::PATH)) {
            unlink(FCPATH . self::PATH);
        }

        Services::resetSingle('settings');
        ShareImage::forget();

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

    public function testACmsPageGetsTheDefaultPictureAndTheWholeSetOfTags(): void
    {
        $this->placePicture(1200, 630);
        setting('Shop.shareImage', self::PATH);
        setting('Shop.name', 'Dielna');
        (new PageService())->create(['is_published' => true], [
            Locales::default() => ['title' => 'Doprava', 'body' => 'Doručujeme.', 'meta_description' => 'Ako doručujeme'],
        ]);

        $body = (string) $this->get('page/doprava')->response()->getBody();

        $this->assertStringContainsString('<meta property="og:image" content="' . base_url(self::PATH) . '">', $body);
        $this->assertStringContainsString('<meta property="og:type" content="website">', $body);
        $this->assertStringContainsString('<meta property="og:site_name" content="Dielna">', $body);
        $this->assertStringContainsString('<meta property="og:title" content="Doprava">', $body);
        $this->assertStringContainsString('<meta property="og:url" content="' . url_to('page', 'doprava') . '">', $body);
        $this->assertStringContainsString('<meta property="og:description" content="Ako doručujeme">', $body);
        $this->assertStringContainsString('<meta name="twitter:title" content="Doprava | Dielna">', $body);
        $this->assertStringContainsString('<meta name="twitter:description" content="Ako doručujeme">', $body);
        $this->assertSame(1, substr_count($body, 'rel="canonical"'));
        $this->assertSame(1, substr_count($body, 'name="description"'));
    }

    public function testACmsPageWithoutADescriptionSendsNoDescriptionTags(): void
    {
        (new PageService())->create(['is_published' => true], [
            Locales::default() => ['title' => 'Doprava', 'body' => '', 'meta_description' => ''],
        ]);

        $body = (string) $this->get('page/doprava')->response()->getBody();

        $this->assertStringNotContainsString('og:description', $body);
        $this->assertStringNotContainsString('twitter:description', $body);
        $this->assertStringContainsString('<meta property="og:title" content="Doprava">', $body);
    }

    public function testAProductWithoutAnImageGetsTheDefaultPicture(): void
    {
        $this->placePicture(1200, 630);
        setting('Shop.shareImage', self::PATH);

        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        (new ProductService())->create(
            ['tax_class_id' => $taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Bez obrázka']],
            ['sku' => 'NOIMG', 'price_gross' => 1000, 'track_stock' => 1, 'stock_on_hand' => 5],
        );

        $body = (string) $this->get('p/bez-obrazka')->response()->getBody();

        $this->assertStringContainsString('<meta property="og:image" content="' . base_url(self::PATH) . '">', $body);
    }

    public function testACorruptFileSendsNoPictureInsteadOfFailing(): void
    {
        if (! is_dir(dirname(FCPATH . self::PATH))) {
            mkdir(dirname(FCPATH . self::PATH), 0o775, true);
        }

        file_put_contents(FCPATH . self::PATH, 'this is not a picture');
        setting('Shop.shareImage', self::PATH);

        $result = $this->get('/');

        $result->assertOK();
        $this->assertStringNotContainsString('og:image', (string) $result->response()->getBody());
        $this->assertStringContainsString('<meta name="twitter:card" content="summary">', (string) $result->response()->getBody());
    }

    public function testAHandEditedPathOutsideThePublicFolderIsIgnored(): void
    {
        setting('Shop.shareImage', '../app/Config/App.php');
        $this->assertNull(ShareImage::default());

        setting('Shop.shareImage', 'assets/brand/logo.svg');
        $this->assertNull(ShareImage::default());
    }

    public function testTheSizeIsReadFromTheCacheAndForgottenWhenTheSettingsAreSaved(): void
    {
        $this->placePicture(1200, 630);
        setting('Shop.shareImage', self::PATH);

        $this->assertSame(1200, $this->width());

        // Same path, another picture: the remembered size stays until the shop's settings are saved
        $this->placePicture(600, 315);
        $this->assertSame(1200, $this->width());

        (new ShopSettings())->cacheForErrorPages();
        $this->assertSame(600, $this->width());
    }

    public function testAMissingFileSendsNoPicture(): void
    {
        setting('Shop.shareImage', self::PATH);

        $this->assertStringNotContainsString('og:image', (string) $this->get('/')->response()->getBody());
    }

    private function width(): ?int
    {
        $share = ShareImage::default();

        return $share === null ? null : $share['width'];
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
