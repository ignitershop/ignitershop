<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use IgniterShop\Shop\Config\SiteImages;
use IgniterShop\Shop\Services\ShopSettings;
use IgniterShop\Testing\AdminFeatureTestCase;
use Tests\Support\Shop\FakeUploads;

require_once __DIR__ . '/../../_support/Shop/uploaded_files.php';

/**
 * Pictures of the content forms uploaded instead of typed paths.
 *
 * @internal
 */
final class AdminSiteImagesTest extends AdminFeatureTestCase
{
    private FakeUploads $uploads;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        $this->uploads = new FakeUploads();
    }

    protected function tearDown(): void
    {
        $this->uploads->cleanUp();
        Services::resetSingle('settings');
        cache()->delete(ShopSettings::CACHE_KEY);

        parent::tearDown();
    }

    public function testAnUploadedPhotoIsStoredUnderPublicAndShownOnTheHomePage(): void
    {
        $this->uploads->send(['uploads' => ['heroImage1' => $this->uploads->jpeg()]]);

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', ['heroImage1Alt' => 'Dielňa']);

        $result->assertRedirectTo(url_to('admin-home-settings'));
        Services::resetSingle('settings');
        $path = (string) setting('Home.heroImage1');

        $this->assertMatchesRegularExpression('#\A' . preg_quote($this->uploads->folder(), '#') . '[0-9a-f]{32}\.jpg\z#', $path);
        $this->assertFileExists(FCPATH . $path);
        $this->assertSame('image/jpeg', mime_content_type(FCPATH . $path));

        $this->uploads->send([]);
        $this->assertStringContainsString('src="' . esc(base_url($path), 'attr') . '"', (string) $this->get('/')->response()->getBody());

        // The form shows it as the preview, with the path under Advanced
        $form = (string) $this->actingAs($this->userInGroup('superadmin'))->get('admin/home-page')->response()->getBody();
        $this->assertStringContainsString('enctype="multipart/form-data"', $form);
        $this->assertStringContainsString('x-data="imageField"', $form);
        $this->assertMatchesRegularExpression('#<img src="' . preg_quote(esc(base_url($path), 'attr'), '#') . '" alt="" x-ref="preview"#', $form);
        $this->assertStringContainsString('name="heroImage1" value="' . esc($path, 'attr') . '"', $form);
    }

    public function testAPhpFileNamedLikeAPictureIsRefused(): void
    {
        $this->uploads->send(['uploads' => ['heroImage1' => $this->uploads->file('<?php echo "x"; ?>', 'jpg')]]);

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', ['heroTitle' => 'Titulok']);

        $result->assertOK();
        $result->assertSee(lang('Shop.siteImages.errors.type'));
        Services::resetSingle('settings');
        $this->assertSame('', setting('Home.heroImage1'));
        $this->assertSame('', setting('Home.heroTitle'));
        $this->assertDirectoryDoesNotExist(FCPATH . $this->uploads->folder());
    }

    public function testAnSvgIsRefused(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>';
        $this->uploads->send(['uploads' => ['photo' => $this->uploads->file($svg, 'svg')]]);

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/about-page', ['title' => 'O nás']);

        $result->assertOK();
        $result->assertSee(lang('Shop.siteImages.errors.type'));
        Services::resetSingle('settings');
        $this->assertSame('', setting('About.photo'));
    }

    public function testATooLargePictureIsRefused(): void
    {
        config(SiteImages::class)->maxBytes = 100;
        $this->uploads->send(['uploads' => ['logo' => $this->uploads->jpeg(200, 200)]]);

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo obchod']);

        $result->assertOK();
        $result->assertSee(esc(lang('Shop.siteImages.errors.tooLarge', ['0'])));
        Services::resetSingle('settings');
        $this->assertSame('', setting('Shop.logo'));
    }

    public function testTheShopAndAdminLogosAreUploaded(): void
    {
        $this->uploads->send(['uploads' => ['logo' => $this->uploads->jpeg(), 'adminLogo' => $this->uploads->jpeg()]]);

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo obchod']);

        $result->assertRedirectTo(url_to('admin-shop-settings'));
        Services::resetSingle('settings');
        $logo      = (string) setting('Shop.logo');
        $adminLogo = (string) setting('Admin.logo');

        $this->assertStringStartsWith($this->uploads->folder(), $logo);
        $this->assertStringStartsWith($this->uploads->folder(), $adminLogo);
        $this->assertNotSame($logo, $adminLogo);
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);

        // Emptying the path under Advanced removes the admin logo again
        $this->uploads->send([]);
        $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo obchod', 'logo' => $logo, 'adminLogo' => ''])->assertRedirect();
        Services::resetSingle('settings');
        $this->assertSame($logo, setting('Shop.logo'));
        $this->assertSame('', setting('Admin.logo'));
    }

    public function testTheDarkAdminLogoIsUploadedAndRemoved(): void
    {
        $this->uploads->send(['uploads' => ['adminLogoDark' => $this->uploads->jpeg()]]);

        $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo obchod'])->assertRedirectTo(url_to('admin-shop-settings'));
        Services::resetSingle('settings');
        $dark = (string) setting('Admin.logoDark');

        $this->assertStringStartsWith($this->uploads->folder(), $dark);
        $this->assertSame('', (string) setting('Admin.logo'));

        // A path that leaves public/ is refused
        $this->uploads->send([]);
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo obchod', 'adminLogoDark' => '../x.svg']);
        $result->assertOK();
        $this->assertStringContainsString(esc(lang('Shop.admin.invalidLogo')), (string) $result->response()->getBody());

        $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo obchod', 'adminLogoDark' => ''])->assertRedirect();
        Services::resetSingle('settings');
        $this->assertSame('', setting('Admin.logoDark'));
    }

    public function testTheShareImageIsUploadedAndRefusesSvgPaths(): void
    {
        $this->uploads->send(['uploads' => ['shareImage' => $this->uploads->jpeg()]]);

        $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo obchod'])->assertRedirectTo(url_to('admin-shop-settings'));
        Services::resetSingle('settings');
        $path = (string) setting('Shop.shareImage');

        $this->assertStringStartsWith($this->uploads->folder(), $path);

        // Share networks do not show SVG
        $this->uploads->send([]);
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo obchod', 'shareImage' => 'assets/brand/share.svg']);
        $result->assertOK();
        $this->assertStringContainsString(esc(lang('Shop.admin.invalidShareImage')), (string) $result->response()->getBody());
        Services::resetSingle('settings');
        $this->assertSame($path, setting('Shop.shareImage'));

        $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo obchod', 'shareImage' => ''])->assertRedirect();
        Services::resetSingle('settings');
        $this->assertSame('', setting('Shop.shareImage'));
    }

    public function testTheLibraryListsUploadedPicturesForStaffWithSettings(): void
    {
        $this->uploads->send(['uploads' => ['heroImage2' => $this->uploads->jpeg()]]);
        $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', [])->assertRedirect();
        Services::resetSingle('settings');
        $path = (string) setting('Home.heroImage2');
        $this->uploads->send([]);

        $list = $this->actingAs($this->userInGroup('superadmin'))->withHeaders(['HX-Request' => 'true'])->get('admin/site-images');
        $list->assertOK();
        $body = (string) $list->response()->getBody();
        $this->assertStringContainsString('data-path="' . esc($path, 'attr') . '"', $body);
        $this->assertStringNotContainsString('<html', $body);

        $this->actingAs($this->admin())->get('admin/site-images')->assertRedirect();
    }

    public function testStaffWithoutSettingsPermissionCannotUpload(): void
    {
        $this->uploads->send(['uploads' => ['heroImage1' => $this->uploads->jpeg()]]);

        $this->postAs($this->admin(), 'admin/home-page', [])->assertRedirect();

        Services::resetSingle('settings');
        $this->assertSame('', setting('Home.heroImage1'));
        $this->assertDirectoryDoesNotExist(FCPATH . $this->uploads->folder());
    }
}
