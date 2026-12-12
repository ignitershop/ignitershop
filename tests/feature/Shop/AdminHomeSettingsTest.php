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
final class AdminHomeSettingsTest extends AdminFeatureTestCase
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

        parent::tearDown();
    }

    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/home-page')->assertRedirect();

        $this->postAs($this->admin(), 'admin/home-page', ['heroTitle' => 'Nie']);
        Services::resetSingle('settings');
        $this->assertSame('', setting('Home.heroTitle'));
    }

    public function testSuperadminSeesTheForm(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin/home-page');

        $result->assertOK();
        $result->assertSee(lang('Shop.homeAdmin.title'));
        $result->assertSee(lang('Shop.homeAdmin.sections.instagram'));
        $this->assertStringContainsString('name="promo2Url"', (string) $result->response()->getBody());
    }

    public function testTheHomePageShowsWhatTheAdminSaved(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', [
            'heroEyebrow'        => ' Ručne od  roku 2010 ',
            'heroTitle'          => 'Veci, ktoré majú',
            'heroAccent'         => 'príbeh.',
            'heroText'           => 'Darčeky z malej dielne.',
            'heroSecondaryLabel' => 'Pre firmy',
            'heroSecondaryUrl'   => '/b2b',
            'heroImage1Alt'      => 'Shelves full of products',
            'heroSticker'        => 'Doprava zdarma od 50 €',
            'statValue'          => '2 dni',
            'statText'           => 'Toľko trvá odoslanie.',
            'bandItems'          => [['label' => 'Darčeky'], ['label' => ' Hračky '], ['label' => '']],
            'featuredTitle'      => 'Čerstvo z dielne',
            'promo1Eyebrow'      => 'Služba',
            'promo1Title'        => 'Prineste si svoje.',
            'promo1Label'        => 'Zistiť viac',
            'promo1Url'          => 'https://example.com/sluzba',
            'instagramUrl'       => 'https://www.instagram.com/demo.shop/',
            'instagramPosts'     => [['image' => '/assets/ig/1.jpg', 'url' => 'https://www.instagram.com/p/ABC/']],
        ]);

        $result->assertRedirectTo(url_to('admin-home-settings'));
        Services::resetSingle('settings');
        $this->assertSame('Ručne od roku 2010', setting('Home.heroEyebrow'));
        $this->assertSame("Darčeky\nHračky", setting('Home.bandItems'));
        $this->assertSame('assets/ig/1.jpg | https://www.instagram.com/p/ABC/', setting('Home.instagramPosts'));
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);

        $body = (string) $this->get('/')->response()->getBody();

        $this->assertStringContainsString('Ručne od roku 2010', $body);
        $this->assertMatchesRegularExpression('#<h1 id="home-title"[^>]*>\s*Veci, ktoré majú\s*<span class="text-accent-ink">príbeh\.</span>#', $body);
        $this->assertStringContainsString('href="' . esc(site_url('b2b'), 'attr') . '" class="btn btn-secondary">Pre firmy</a>', $body);
        $this->assertStringContainsString('Shelves full of products', $body);
        $this->assertStringContainsString('Doprava zdarma od 50 €', $body);
        $this->assertStringContainsString('data-home-stat', $body);
        $this->assertStringContainsString('Čerstvo z dielne', $body);
        $this->assertStringContainsString('href="' . esc('https://example.com/sluzba', 'attr') . '"', $body);
        $this->assertStringContainsString('@demo.shop', $body);
        // The one post, the rest are placeholders linking to the profile
        $this->assertSame(1, substr_count($body, 'href="' . esc('https://www.instagram.com/p/ABC/', 'attr') . '"'));

        // The band lists the lines once for screen readers: every other copy (the repeats
        // that fill the track and the second track for the loop) is hidden
        $band = preg_match('#<nav class="marquee.*?</nav>#s', $body, $match) === 1 ? $match[0] : '';
        $this->assertGreaterThan(2, substr_count($band, 'Hračky'));
        $visible = preg_match('#<ul class="marquee-track[^>]*x-ref="track">.*?</ul>#s', $band, $match) === 1 ? $match[0] : '';
        $this->assertSame(1, preg_match_all('#<li class="whitespace-nowrap">\s*Hračky\s*</li>#', $visible));
        $this->assertStringContainsString('aria-hidden="true"', $band);
    }

    public function testTheBandLinksEachCategoryOnceForKeyboardAndScreenReaders(): void
    {
        $category = (new CategoryService())->create(['is_active' => 1], [Locales::default() => ['name' => 'Doplnky'], Locales::second() => ['name' => 'Accessories']]);
        $slug     = (string) $this->grabFromDatabase('category_translations', 'slug', ['category_id' => $category, 'locale' => Locales::default()]);

        $body = (string) $this->get('/')->response()->getBody();
        $band = preg_match('#<nav class="marquee.*?</nav>#s', $body, $match) === 1 ? $match[0] : '';
        $href = 'href="' . esc(url_to('shop-category', $slug), 'attr') . '"';

        // The category is repeated to fill the track; a keyboard reaches one link only
        preg_match_all('#<a ' . preg_quote($href, '#') . '[^>]*>#', $band, $links);
        $this->assertGreaterThan(2, count($links[0]));
        $reachable = array_filter($links[0], static fn (string $link): bool => ! str_contains($link, 'tabindex="-1"'));
        $this->assertCount(1, $reachable);

        // ... in the first, visible copy, inside an item a screen reader reads
        $visible = preg_match('#<ul class="marquee-track[^>]*x-ref="track">.*?</ul>#s', $band, $first) === 1 ? $first[0] : '';
        $this->assertSame(1, preg_match_all('#<li class="whitespace-nowrap">\s*<a ' . preg_quote($href, '#') . '(?![^>]*tabindex)[^>]*>#', $visible));
    }

    public function testLinksMustBeHttpsOrAPathOnTheSite(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/home-page', [
            'heroPrimaryUrl' => 'javascript:alert(1)',
            'promo2Url'      => 'http://example.com',
            'heroImage1'     => '../app/Config/App.php',
        ]);

        $result->assertOK();
        $result->assertSee(lang('Shop.homeAdmin.invalidUrl'));
        $result->assertSee(lang('Shop.admin.invalidLogo'));
        Services::resetSingle('settings');
        $this->assertSame('', setting('Home.heroPrimaryUrl'));
    }

    public function testWithoutSettingsTheHomePageUsesTheDefaults(): void
    {
        $body = (string) $this->get('/')->response()->getBody();

        // Title is the shop name; without products the slideshow shows the
        // two photo placeholders; no stat, no promos and no Instagram
        $this->assertMatchesRegularExpression('#<h1 id="home-title"[^>]*>\s*' . preg_quote(esc((string) setting('Shop.name')), '#') . '\s*</h1>#', $body);
        $this->assertSame(2, substr_count($body, 'data-slide='));
        $this->assertSame(2, substr_count($body, '<span class="placeholder-image size-full"'));
        $this->assertStringNotContainsString('data-home-stat', $body);
        $this->assertStringNotContainsString('data-home-promos', $body);
        $this->assertStringNotContainsString('data-home-instagram', $body);
        $this->assertStringContainsString(esc(lang('Shop.home.newest')), $body);
    }
}
