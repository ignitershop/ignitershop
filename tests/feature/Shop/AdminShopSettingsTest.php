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

    public function testSuperadminSetsTheHomeTitleAndTheReturnDays(): void
    {
        $superadmin = $this->userInGroup('superadmin');

        $this->postAs($superadmin, 'admin/shop', ['name' => 'Demo', 'homeTitle' => "  Gifts \n | Demo ", 'returnDays' => '30'])->assertRedirectTo(url_to('admin-shop-settings'));
        Services::resetSingle('settings');
        $this->assertSame('Gifts | Demo', $this->homeTitle());
        $this->assertSame(30, ShopSettings::returnDays());

        // Empty again: the defaults apply
        $this->postAs($superadmin, 'admin/shop', ['name' => 'Demo', 'homeTitle' => '', 'returnDays' => '']);
        Services::resetSingle('settings');
        $this->assertSame(14, ShopSettings::returnDays());
        $this->assertSame('', $this->homeTitle());
    }

    public function testAFormWithoutTheNewFieldsKeepsThem(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $this->postAs($superadmin, 'admin/shop', ['name' => 'Demo', 'homeTitle' => 'Gifts | Demo', 'returnDays' => '30']);

        // A form override that has no such inputs
        $this->postAs($superadmin, 'admin/shop', ['name' => 'Demo 2', 'description' => 'x']);
        Services::resetSingle('settings');

        $this->assertSame('Demo 2', setting('Shop.name'));
        $this->assertSame('Gifts | Demo', $this->homeTitle());
        $this->assertSame(30, ShopSettings::returnDays());
    }

    public function testReturnDaysFallBackToTheConfigAndZeroMeansNoPolicy(): void
    {
        config(Shop::class)->returnDays = 21;
        $this->assertSame(21, ShopSettings::returnDays());

        config(Shop::class)->returnDays = 0;
        $this->assertSame(0, ShopSettings::returnDays());

        // A stored number wins; junk in the store does not
        setting('Shop.returnDays', '10');
        $this->assertSame(10, ShopSettings::returnDays());
        setting('Shop.returnDays', '1e3');
        $this->assertSame(0, ShopSettings::returnDays());
    }

    public function testReturnDaysMustBeAPositiveNumberOfDays(): void
    {
        foreach (['0', '-3', 'abc', '366'] as $days) {
            $result = $this->postAs($this->userInGroup('superadmin'), 'admin/shop', ['name' => 'Demo', 'returnDays' => $days]);

            $result->assertSee(lang('Shop.admin.formHasErrors'));
        }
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

    private function homeTitle(): string
    {
        return (string) setting('Shop.homeTitle');
    }
}
