<?php

declare(strict_types=1);

namespace Tests\Feature\Pages;

use Closure;
use CodeIgniter\Config\Services;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Settings\Config\Seller;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;

/**
 * The storefront page route and the footer the shop layout renders.
 *
 * @internal
 */
final class PageRoutesTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    private PageService $pages;

    /**
     * @var (Closure(): void)|null
     */
    private ?Closure $toEnglish = null;

    protected function setUp(): void
    {
        parent::setUp();

        // The settings service caches what it read; start from the database.
        Services::resetSingle('settings');
        $this->pages = new PageService();
    }

    protected function tearDown(): void
    {
        if ($this->toEnglish instanceof Closure) {
            Events::removeListener('post_controller_constructor', $this->toEnglish);
        }
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testTheTitleEndsWithTheShopNameUnlessAMetaTitleIsSet(): void
    {
        setting('Shop.name', 'Klapak');
        $this->pages->create(['is_published' => true], [Locales::default() => ['title' => 'Doprava', 'body' => 'x']]);
        $this->pages->create(['is_published' => true], [Locales::default() => ['title' => 'Platba', 'body' => 'x', 'meta_title' => 'Ako zaplatit']]);

        $this->assertInBody($this->get('page/doprava'), '<title>Doprava | Klapak</title>');
        $this->assertInBody($this->get('page/platba'), '<title>Ako zaplatit</title>');
    }

    public function testTheTitleSuffixFollowsTheCatalogRule(): void
    {
        setting('Shop.name', 'Klapak');
        $long = str_repeat('Dlhy nazov ', 6);
        $this->pages->create(['is_published' => true], [Locales::default() => ['title' => 'O obchode Klapak', 'body' => 'x']]);
        $this->pages->create(['is_published' => true], [Locales::default() => ['title' => trim($long), 'body' => 'x']]);

        // Already ends with the shop name: no second one
        $this->assertInBody($this->get('page/o-obchode-klapak'), '<title>O obchode Klapak</title>');
        // Too long with the shop name: the title alone, as for categories and products
        $result = $this->get('page/' . url_title(trim($long), '-', true));
        $result->assertOK();
        $this->assertNotInBody($result, '| Klapak</title>');
        // Cut to the title length, as the catalog does
        $this->assertInBody($result, '<title>Dlhy nazov Dlhy nazov');
        $this->assertInBody($result, '…</title>');
    }

    public function testShowsAPublishedPageWithItsBodyEscaped(): void
    {
        $this->pages->create(['is_published' => true], [
            Locales::default() => ['title' => 'Doprava', 'body' => "Doručujeme do 3 dní.\n\n<script>alert(1)</script>", 'meta_description' => 'Ako doručujeme'],
        ]);

        $result = $this->get('page/doprava');

        $result->assertOK();
        $result->assertSee('Doprava', 'h1');
        $this->assertInBody($result, '<p>Doručujeme do 3 dní.</p>');
        $this->assertInBody($result, '&lt;script&gt;alert(1)&lt;/script&gt;');
        $this->assertNotInBody($result, '<script>alert(1)');
        $this->assertInBody($result, '<meta name="description" content="Ako doručujeme">');
        $this->assertInBody($result, '<link rel="canonical" href="' . url_to('page', 'doprava') . '">');
    }

    public function testUnpublishedAndUnknownPagesAreNotFound(): void
    {
        $pageId = $this->pages->create([], [Locales::default() => ['title' => 'Koncept', 'body' => 'Tajné']]);

        $this->assertNotFound('page/koncept');
        $this->assertNotFound('page/neexistuje');

        $this->pages->setPublished($pageId, true);
        $this->get('page/koncept')->assertOK();

        $this->pages->setPublished($pageId, false);
        $this->assertNotFound('page/koncept');
    }

    public function testEnglishLocaleUsesTheEnglishSlug(): void
    {
        $this->pages->create(['is_published' => true], [
            Locales::default() => ['title' => 'Doprava', 'body' => 'Po slovensky'],
            Locales::second()  => ['title' => 'Shipping', 'body' => 'In English'],
        ]);
        $this->pages->create(['is_published' => true], [Locales::default() => ['title' => 'Len slovensky', 'body' => 'Iba SK']]);

        $this->inEnglish();

        $page = $this->get('page/shipping');
        $page->assertOK();
        $page->assertSee('In English');

        $redirect = $this->get('page/doprava');
        $redirect->assertRedirectTo(url_to('page', 'shipping'));
        $this->assertSame(301, $redirect->response()->getStatusCode());

        $this->get('page/len-slovensky')->assertSee('Iba SK');
    }

    public function testEnglishSlugIsNotFoundInSlovak(): void
    {
        $this->pages->create(['is_published' => true], [
            Locales::default() => ['title' => 'Doprava'],
            Locales::second()  => ['title' => 'Shipping'],
        ]);

        $this->assertNotFound('page/shipping');
    }

    public function testFooterShowsSellerDetailsAndFooterLinks(): void
    {
        (new SellerSettings())->save([
            'companyName' => 'Demo & Sons Ltd',
            'companyId'   => '12345678',
            'taxId'       => '2023456789',
            'vatId'       => 'SK2023456789',
            'street'      => 'Main Street 1',
            'city'        => 'Riverside',
            'zip'         => '23456',
            'email'       => 'obchod@example.com',
            'phone'       => '+1 202 555 0123',
        ]);
        $this->pages->create(['is_published' => true, 'show_in_footer' => true], [Locales::default() => ['title' => 'Obchodné podmienky']]);
        $this->pages->create(['is_published' => true], [Locales::default() => ['title' => 'Mimo pätičky']]);
        $this->pages->create(['show_in_footer' => true], [Locales::default() => ['title' => 'Nezverejnená']]);

        $result = $this->get('/');

        $result->assertOK();
        $this->assertInBody($result, 'Demo &amp; Sons Ltd');
        $this->assertInBody($result, 'Main Street 1');
        $this->assertInBody($result, '23456 Riverside');
        $this->assertInBody($result, lang('Pages.footer.companyId', ['12345678']));
        $this->assertInBody($result, lang('Pages.footer.vatId', ['SK2023456789']));
        $this->assertInBody($result, 'href="mailto:obchod@example.com"');
        $this->assertInBody($result, 'href="tel:+12025550123"');
        $this->assertInBody($result, 'href="' . url_to('page', 'obchodne-podmienky') . '"');
        $this->assertNotInBody($result, 'href="' . url_to('page', 'mimo-paticky') . '"');
        $this->assertNotInBody($result, 'Nezverejnená');
    }

    public function testFooterIsOnEveryStorefrontPage(): void
    {
        $this->get('/')->assertSee(lang('Pages.footer.seller'));
        $this->get('cart')->assertSee(lang('Pages.footer.seller'));
        // Defaults apply until the settings are saved.
        $this->get('/')->assertSee(config(Seller::class)->companyName);
    }

    /**
     * Serves the following requests in English, the way a locale switch
     * would set it once the controller runs.
     */
    private function inEnglish(): void
    {
        $this->toEnglish = static function (): void {
            service('request')->setLocale(Locales::second());
        };

        Events::on('post_controller_constructor', $this->toEnglish);
    }

    /**
     * Searches the raw HTML; assertSee() goes through a DOM that turns
     * every non-ASCII character into an entity.
     */
    private function assertInBody(TestResponse $result, string $needle): void
    {
        $this->assertStringContainsString($needle, (string) $result->response()->getBody());
    }

    private function assertNotInBody(TestResponse $result, string $needle): void
    {
        $this->assertStringNotContainsString($needle, (string) $result->response()->getBody());
    }

    private function assertNotFound(string $path): void
    {
        $notFound = false;

        try {
            $this->get($path);
        } catch (PageNotFoundException) {
            $notFound = true;
        }

        $this->assertTrue($notFound, $path . ' should be a 404.');
    }
}
