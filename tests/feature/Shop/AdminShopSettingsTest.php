<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Shop\Services\ShopSettings;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * @internal
 */
final class AdminShopSettingsTest extends AdminFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The settings service caches what it read; start from the database.
        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');
        cache()->delete(ShopSettings::CACHE_KEY);
        cache()->delete(ShopSettings::LOGO_CACHE_KEY);

        parent::tearDown();
    }

    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/shop')->assertRedirect();

        $this->postAs($this->admin(), 'admin/shop', ['name' => 'Nie', 'description' => '']);
        Services::resetSingle('settings');
        $this->assertSame(config(Shop::class)->name, setting('Shop.name'));
    }

    public function testSuperadminSeesTheDefaults(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin/shop');

        $result->assertOK();
        $result->assertSee(lang('Shop.admin.title'));
        $this->assertStringContainsString('value="' . esc(config(Shop::class)->name, 'attr') . '"', (string) $result->response()->getBody());
    }

    public function testTheLogoIsCachedForTheErrorPages(): void
    {
        $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo', 'logo' => '/assets/brand/shop.svg']);

        $this->assertSame('assets/brand/shop.svg', cache(ShopSettings::LOGO_CACHE_KEY));
    }

    public function testSuperadminRenamesTheShop(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/shop', [
            'name'        => '  Demo Dielňa ',
            'description' => "Everyday\n  goods, well made.",
        ]);

        $result->assertRedirectTo(url_to('admin-shop-settings'));
        Services::resetSingle('settings');
        $this->assertSame('Demo Dielňa', setting('Shop.name'));
        $this->assertSame('Everyday goods, well made.', setting('Shop.description'));
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);
        // Cached for the error pages, which never query the database
        $this->assertSame('Demo Dielňa', cache(ShopSettings::CACHE_KEY));
        $this->assertSame('', cache(ShopSettings::LOGO_CACHE_KEY));

        // The storefront uses it at once
        $home = $this->get('/');
        $home->assertSee('Demo Dielňa');
        $this->assertStringContainsString('<meta name="description" content="Everyday goods, well made.">', (string) $home->response()->getBody());
    }

    public function testAnEmptyDescriptionFallsBackToTheGenericOne(): void
    {
        $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo Dielňa', 'description' => '']);

        $home = $this->get('/');
        $this->assertStringContainsString('content="' . esc(lang('Shop.home.description', ['Demo Dielňa'])) . '"', (string) $home->response()->getBody());
    }

    public function testTheNameIsRequired(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => '  ', 'description' => '']);

        $result->assertOK();
        $result->assertSee(lang('Shop.admin.formHasErrors'));
        Services::resetSingle('settings');
        $this->assertSame(config(Shop::class)->name, setting('Shop.name'));
    }
}
