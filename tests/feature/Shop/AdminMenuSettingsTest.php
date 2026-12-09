<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;

/**
 * @internal
 */
final class AdminMenuSettingsTest extends AdminFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/menu')->assertRedirect();
    }

    public function testWithoutAMenuTheHeaderListsTheCategories(): void
    {
        (new CategoryService())->create([], [Locales::default() => ['name' => 'Doplnky']]);

        $nav = $this->siteNav();

        $this->assertStringContainsString('href="' . url_to('shop-category', 'doplnky') . '"', $nav);
    }

    public function testTheHeaderShowsTheSavedMenu(): void
    {
        (new CategoryService())->create([], [Locales::default() => ['name' => 'Doplnky']]);

        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/menu', ['items' => [
            ['label' => ' Obchod ', 'url' => '', 'side' => 'left', 'categories' => '1'],
            ['label' => 'Na mieru', 'url' => '/made-to-measure', 'side' => 'left'],
            ['label' => '', 'url' => '/ignored'],
            ['label' => 'O nás', 'url' => '/about', 'side' => 'right'],
            ['label' => 'Blog', 'url' => 'https://blog.example.com', 'side' => 'nowhere'],
        ]]);

        $result->assertRedirectTo(url_to('admin-menu-settings'));
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);
        Services::resetSingle('settings');

        $body = (string) $this->get('/')->response()->getBody();
        $nav  = $this->siteNav($body);

        // "Obchod" has no link, its arrow opens the categories
        $this->assertMatchesRegularExpression('#<button[^>]*x-on:click="toggle\(\)"[^>]*>\s*Obchod#', $nav);
        $this->assertStringContainsString('href="' . url_to('shop-category', 'doplnky') . '"', $nav);
        $this->assertStringContainsString('href="' . site_url('made-to-measure') . '"', $nav);
        $this->assertStringNotContainsString('ignored', $body);
        // An unknown side is left
        $this->assertStringContainsString('href="https://blog.example.com"', $nav);
        // A right entry is in the mobile menu and right of the logo on large screens
        $this->assertMatchesRegularExpression('#<li class="group/navitem relative lg:hidden"[^>]*>\s*<div[^>]*>\s*<a href="' . preg_quote(site_url('about'), '#') . '"#', $nav);
        $this->assertMatchesRegularExpression('#<nav aria-label="' . preg_quote(esc(lang('Shop.nav.more')), '#') . '" class="hidden lg:block">.*?' . preg_quote(site_url('about'), '#') . '#s', $body);
    }

    public function testInvalidLinksAreRefused(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/menu', ['items' => [
            ['label' => 'Zlý', 'url' => 'javascript:alert(1)'],
            ['label' => 'Bez odkazu', 'url' => ''],
        ]]);

        $result->assertOK();
        $result->assertSee(lang('Shop.homeAdmin.invalidUrl'));
        $result->assertSee(lang('Shop.menuAdmin.urlRequired'));
        Services::resetSingle('settings');
        $this->assertNull(setting('Shop.menu'));
    }

    public function testAnEmptyFormRestoresTheCategories(): void
    {
        $admin = $this->userInGroup('superadmin');
        $this->postAs($admin, 'admin/menu', ['items' => [['label' => 'O nás', 'url' => '/about']]]);
        $this->postAs($admin, 'admin/menu', ['items' => [['label' => '', 'url' => '']]])->assertRedirect();

        Services::resetSingle('settings');
        $this->assertNull(setting('Shop.menu'));
    }

    private function siteNav(?string $body = null): string
    {
        $body ??= (string) $this->get('/')->response()->getBody();

        return preg_match('#<nav id="site-nav".*?</nav>\s*<a href#s', $body, $match) === 1 ? $match[0] : '';
    }
}
