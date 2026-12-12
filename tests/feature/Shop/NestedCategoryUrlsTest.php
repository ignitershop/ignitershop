<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Shop\Libraries\CategoryUrl;
use IgniterShop\Shop\Libraries\Sitemap;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use InvalidArgumentException;
use SimpleXMLElement;

/**
 * A category's address is the path of its slugs (`/c/home/kitchen/pans`);
 * a path that is not the real one redirects to it.
 *
 * @internal
 */
final class NestedCategoryUrlsTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected $seed = TaxRatesSeeder::class;
    private CategoryService $categories;
    private int $accessories;
    private int $hats;
    private int $caps;
    private int $gifts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->categories  = new CategoryService();
        $taxClassId        = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $this->accessories = $this->category('Doplnky', 'Accessories');
        $this->hats        = $this->category('Čiapky', 'Hats', $this->accessories);
        $this->caps        = $this->category('Šiltovky', 'Caps', $this->hats);
        $this->gifts       = $this->category('Darčeky', 'Gifts');

        $products  = new ProductService();
        $productId = $products->create(
            ['tax_class_id' => $taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Šiltovka'], Locales::second() => ['name' => 'Cap']],
            ['sku' => 'CAP-1', 'price_gross' => 1790, 'track_stock' => 1, 'stock_on_hand' => 5],
        );
        $products->setCategories($productId, [$this->caps]);
        (new Sitemap())->forget();
    }

    public function testANestedPathRendersTheCategory(): void
    {
        $this->get('c/doplnky')->assertOK();
        $this->get('c/doplnky/ciapky')->assertOK();

        $page = $this->get('c/doplnky/ciapky/siltovky');
        $page->assertOK();
        $page->assertSee('Šiltovka');

        $body = $this->body($page);
        $this->assertStringContainsString('<link rel="canonical" href="' . site_url('c/doplnky/ciapky/siltovky') . '">', $body);
        // The breadcrumbs and their schema.org list point at the nested paths
        $this->assertStringContainsString('href="' . site_url('c/doplnky/ciapky') . '"', $body);
        $this->assertStringContainsString('"name":"Čiapky","item":"' . site_url('c/doplnky/ciapky') . '"', $body);
        $this->assertStringContainsString('"name":"Šiltovky","item":"' . site_url('c/doplnky/ciapky/siltovky') . '"', $body);
    }

    public function testAFlatPathRedirectsToTheCanonicalOneKeepingTheQuery(): void
    {
        $result = $this->get('c/ciapky?sort=price_asc&page=2&utm=x');

        $this->assertSame(301, $result->response()->getStatusCode());
        $this->assertSame(site_url('c/doplnky/ciapky') . '?sort=price_asc&page=2&utm=x', $result->response()->getHeaderLine('Location'));

        $this->assertRedirectsTo('c/siltovky', site_url('c/doplnky/ciapky/siltovky'));
    }

    public function testAWrongParentRedirects(): void
    {
        $this->assertRedirectsTo('c/darceky/ciapky', site_url('c/doplnky/ciapky'));
        $this->assertRedirectsTo('c/doplnky/siltovky', site_url('c/doplnky/ciapky/siltovky'));
    }

    public function testAnUnknownSlugIsNotFound(): void
    {
        foreach (['c/nope', 'c/doplnky/nope', 'c/doplnky/ciapky/nope'] as $path) {
            $notFound = false;

            try {
                $this->get($path);
            } catch (PageNotFoundException) {
                $notFound = true;
            }

            $this->assertTrue($notFound, $path . ' should be a 404.');
        }
    }

    public function testMovingACategoryRedirectsTheOldPath(): void
    {
        $this->categories->move($this->hats, $this->gifts);

        $this->get('c/darceky/ciapky')->assertOK();
        $this->assertRedirectsTo('c/doplnky/ciapky', site_url('c/darceky/ciapky'));
        $this->assertRedirectsTo('c/doplnky/ciapky/siltovky', site_url('c/darceky/ciapky/siltovky'));
    }

    public function testTheMenuTheSitemapAndTheFooterUseNestedPaths(): void
    {
        $home = $this->body($this->get('/'));
        $nav  = preg_match('#<nav id="site-nav".*?</nav>#s', $home, $match) === 1 ? $match[0] : '';
        $this->assertStringContainsString('href="' . site_url('c/doplnky') . '"', $nav);
        $this->assertStringContainsString('href="' . site_url('c/doplnky/ciapky') . '"', $nav);
        $this->assertStringNotContainsString('href="' . site_url('c/ciapky') . '"', $home);

        $xml = simplexml_load_string((string) $this->get('sitemap.xml')->response()->getBody());
        $this->assertInstanceOf(SimpleXMLElement::class, $xml);
        $locs = [];

        foreach ($xml->url as $url) {
            $locs[] = (string) $url->loc;
        }

        $this->assertContains(site_url('c/doplnky/ciapky/siltovky'), $locs);
        $this->assertContains(site_url('c/doplnky/ciapky'), $locs);
        $this->assertNotContains(site_url('c/ciapky'), $locs);
    }

    public function testEachLocaleBuildsItsPathFromItsOwnSlugs(): void
    {
        setting('Languages.enabled', [Locales::second()]);
        $second = Locales::second();

        $this->assertSame(site_url('c/doplnky/ciapky/siltovky'), CategoryUrl::for($this->caps, Locales::default()));
        $this->assertSame(site_url($second . '/c/accessories/hats/caps'), CategoryUrl::for($this->caps, $second));

        // hreflang and the canonical link of the page
        $body = $this->body($this->get('c/doplnky/ciapky'));
        $this->assertStringContainsString('hreflang="' . $second . '" href="' . site_url($second . '/c/accessories/hats') . '"', $body);
        $this->assertStringContainsString('hreflang="' . Locales::default() . '" href="' . site_url('c/doplnky/ciapky') . '"', $body);

        // The English page: canonical and menu in English slugs; the Slovak path redirects to it
        $this->get($second . '/c/accessories/hats')->assertOK();
        $this->assertRedirectsTo($second . '/c/hats', site_url($second . '/c/accessories/hats'));
        $this->assertRedirectsTo($second . '/c/ciapky', site_url($second . '/c/accessories/hats'));
        $english = $this->body($this->get($second . '/c/accessories/hats'));
        $this->assertStringContainsString('<link rel="canonical" href="' . site_url($second . '/c/accessories/hats') . '">', $english);
        $this->assertStringContainsString('href="' . site_url($second . '/c/accessories/hats/caps') . '"', $english);

        // The sitemap lists each language's own path
        $xml = (string) $this->get('sitemap.xml')->response()->getBody();
        $this->assertStringContainsString(site_url($second . '/c/accessories/hats/caps'), $xml);
    }

    public function testAPathBelowAnInactiveParentIsNotFound(): void
    {
        $this->db->table('categories')->where('id', $this->accessories)->update(['is_active' => 0]);

        $this->assertNotFound('c/doplnky/ciapky');
        $this->assertNotFound('c/ciapky');
        $this->assertNotFound('c/doplnky');
    }

    public function testAFormerSlugInANestedPathRedirectsOnceToTheNewPath(): void
    {
        $this->categories->saveTranslation($this->hats, Locales::default(), ['name' => 'Čiapky', 'slug' => 'klobuky']);

        $this->assertRedirectsTo('c/doplnky/ciapky', site_url('c/doplnky/klobuky'));
        $this->assertRedirectsTo('c/doplnky/ciapky/siltovky', site_url('c/doplnky/klobuky/siltovky'));
        $this->get('c/doplnky/klobuky/siltovky')->assertOK();
    }

    public function testACategoryWithoutASlugInTheSecondLocaleUsesTheDefaultSlug(): void
    {
        setting('Languages.enabled', [Locales::second()]);
        $this->categories->deleteTranslation($this->caps, Locales::second());
        $second = Locales::second();

        $this->assertSame(site_url($second . '/c/accessories/hats/siltovky'), CategoryUrl::for($this->caps, $second));
        $this->get($second . '/c/accessories/hats/siltovky')->assertOK();
    }

    public function testCaseVariantsAreOneRedirectAwayNeverAChain(): void
    {
        $this->assertRedirectsTo('c/Doplnky/Ciapky', site_url('c/doplnky/ciapky'));
        $this->get('c/doplnky/ciapky')->assertOK();
        // Slashes at the end or in the middle give the page itself or one redirect
        $this->assertContains($this->get('c/doplnky/ciapky/')->response()->getStatusCode(), [200, 301]);
        $this->assertContains($this->get('c/doplnky//ciapky')->response()->getStatusCode(), [200, 301]);
    }

    public function testCategoryUrlRefusesAHiddenCategoryAndALanguageThatIsOff(): void
    {
        $this->db->table('categories')->where('id', $this->gifts)->update(['is_active' => 0]);
        $this->expectException(InvalidArgumentException::class);

        CategoryUrl::for($this->gifts);
    }

    public function testCategoryUrlRefusesALanguageThatIsNotSwitchedOn(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CategoryUrl::for($this->hats, 'de');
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

    private function assertRedirectsTo(string $path, string $location): void
    {
        $result = $this->get($path);

        $this->assertSame(301, $result->response()->getStatusCode(), $path);
        $this->assertSame($location, $result->response()->getHeaderLine('Location'), $path);
    }

    private function body(TestResponse $result): string
    {
        return (string) $result->response()->getBody();
    }

    private function category(string $skName, string $enName, ?int $parentId = null): int
    {
        return $this->categories->create(
            ['parent_id' => $parentId, 'is_active' => 1],
            [Locales::default() => ['name' => $skName], Locales::second() => ['name' => $enName]],
        );
    }
}
