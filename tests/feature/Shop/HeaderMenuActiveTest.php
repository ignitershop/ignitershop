<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Shop\Libraries\CategoryUrl;
use IgniterShop\Shop\Services\MenuSettings;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\CategoryView;
use IgniterShop\Shop\ViewModels\MenuItem;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * The header menu marks the section the page is in: a parent of the shown
 * category is active (aria-current="true"), the page itself is current.
 *
 * @internal
 */
final class HeaderMenuActiveTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected $seed = TaxRatesSeeder::class;
    private int $home;
    private int $kitchen;
    private int $pans;

    protected function setUp(): void
    {
        parent::setUp();

        $this->home    = $this->category('Home');
        $this->kitchen = $this->category('Kitchen', $this->home);
        $this->pans    = $this->category('Pans', $this->kitchen);
        $this->category('Garden');

        $products  = new ProductService();
        $taxClass  = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $productId = $products->create(
            ['tax_class_id' => $taxClass, 'status' => 'active'],
            [Locales::default() => ['name' => 'Wok']],
            ['sku' => 'WOK-1', 'price_gross' => 1000, 'track_stock' => 1, 'stock_on_hand' => 5],
        );
        $products->setCategories($productId, [$this->pans]);
    }

    public function testAParentIsActiveOnASubcategoryPage(): void
    {
        $body = $this->categoryPage('kitchen');

        $this->assertSame(['home' => ' aria-current="true"', 'garden' => ''], $this->topLinks($body));
        $this->assertSame(' aria-current="page"', $this->link($body, 'kitchen'));
        // The visual active style on the section, none on the unrelated item
        $this->assertMatchesRegularExpression('#/c/(?:[a-z0-9-]+/)*home"\s+class="[^"]*flex-1 lg:border-b-\[3px\]#', $body);
        $this->assertDoesNotMatchRegularExpression('#/c/(?:[a-z0-9-]+/)*garden"\s+class="[^"]*lg:border-b-\[3px\]#', $body);
    }

    public function testTheCategoryPageItselfIsTheCurrentPage(): void
    {
        $body = $this->categoryPage('home');

        $this->assertSame(' aria-current="page"', $this->topLinks($body)['home']);
        $this->assertSame('', $this->topLinks($body)['garden']);
    }

    public function testATopItemIsActiveOnAGrandchildPageNotListedInThePanel(): void
    {
        $body = $this->categoryPage('pans');

        $this->assertSame(' aria-current="true"', $this->topLinks($body)['home']);
        $this->assertSame('', $this->topLinks($body)['garden']);
        // The panel lists the subcategories only: Kitchen is the section of Pans
        $this->assertSame(' aria-current="true"', $this->link($body, 'kitchen'));
    }

    public function testATopItemIsActiveOnAProductPageInTheSubtree(): void
    {
        $body = $this->visit(url_to('shop-product', 'wok'));

        $this->assertSame(' aria-current="true"', $this->topLinks($body)['home']);
        $this->assertSame('', $this->topLinks($body)['garden']);
    }

    public function testTheMobileMenuMarksTheSectionToo(): void
    {
        $body   = $this->categoryPage('kitchen');
        $mobile = substr($body, (int) strpos($body, 'id="site-menu"'));

        $this->assertMatchesRegularExpression('#<a href="[^"]*/c/(?:[a-z0-9-]+/)*home"[^>]*text-accent-ink[^>]*aria-current="true"#', $mobile);
        $this->assertMatchesRegularExpression('#<a href="[^"]*/c/(?:[a-z0-9-]+/)*kitchen"[^>]*aria-current="page"#', $mobile);
        $this->assertDoesNotMatchRegularExpression('#<a href="[^"]*/c/(?:[a-z0-9-]+/)*garden"[^>]*aria-current#', $mobile);
    }

    public function testAStoredEntryListingCategoriesIsActiveInTheirSubtree(): void
    {
        (new MenuSettings())->save([
            ['label' => 'Shop', 'url' => '', 'side' => 'left', 'categories' => true],
            ['label' => 'Kitchen', 'url' => '/c/kitchen', 'side' => 'left', 'categories' => false],
            ['label' => 'About', 'url' => '/about', 'side' => 'left', 'categories' => false],
        ]);
        Services::resetSingle('settings');

        $items = (new MenuSettings())->items($this->navigation(), site_url('c/pans'), [$this->home, $this->kitchen, $this->pans]);

        $this->assertTrue($items[0]->active);
        $this->assertFalse($items[0]->current);
        $this->assertSame([true, false], array_column($items[0]->children, 'active'));
        // An entry that links to a category on the way down
        $this->assertTrue($items[1]->active);
        $this->assertFalse($items[1]->current);
        $this->assertFalse($items[2]->active);
    }

    public function testAStoredCategoryLinkWithAQueryOrANestedPathStillMatches(): void
    {
        (new MenuSettings())->save([
            ['label' => 'Sale', 'url' => '/c/kitchen?sort=price#top', 'side' => 'left', 'categories' => false],
            ['label' => 'Nested', 'url' => '/c/home/kitchen/', 'side' => 'left', 'categories' => false],
            ['label' => 'Blog', 'url' => 'https://blog.example.com/c/kitchen', 'side' => 'left', 'categories' => false],
        ]);
        Services::resetSingle('settings');

        $items = (new MenuSettings())->items($this->navigation(), site_url('c/pans'), [$this->home, $this->kitchen, $this->pans]);

        $this->assertTrue($items[0]->active);
        $this->assertTrue($items[1]->active);
        $this->assertFalse($items[2]->active);
    }

    public function testAnOverrideWithoutTheActiveKeyOfAChildStillRenders(): void
    {
        $item = new MenuItem('Home', 'https://example.com/c/home', false, [
            ['label' => 'Kitchen', 'url' => 'https://example.com/c/kitchen', 'current' => true],
            ['label' => 'Pans', 'url' => 'https://example.com/c/pans', 'current' => false],
        ], MenuItem::LEFT, null, true);

        $html = view('IgniterShop\\Shop\\Views\\Shop\\_menu_item', ['item' => $item, 'index' => 0, 'navLink' => 'link', 'mobileOnly' => false], ['saveData' => false]);

        $this->assertStringContainsString('aria-current="true"', $html);
        $this->assertMatchesRegularExpression('#/c/kitchen"[^>]*aria-current="page"#', $html);
        $this->assertDoesNotMatchRegularExpression('#/c/pans"[^>]*aria-current#', $html);
    }

    public function testTheMobileMenuMarksTheSectionOnAProductPage(): void
    {
        $body   = $this->visit(url_to('shop-product', 'wok'));
        $mobile = substr($body, (int) strpos($body, 'id="site-menu"'));

        $this->assertMatchesRegularExpression('#<a href="[^"]*/c/(?:[a-z0-9-]+/)*home"[^>]*text-accent-ink[^>]*aria-current="true"#', $mobile);
        $this->assertDoesNotMatchRegularExpression('#<a href="[^"]*/c/(?:[a-z0-9-]+/)*garden"[^>]*aria-current#', $mobile);
    }

    public function testAStoredEntryIsCurrentOnItsOwnPage(): void
    {
        (new MenuSettings())->save([['label' => 'About', 'url' => '/about', 'side' => 'left', 'categories' => false]]);
        Services::resetSingle('settings');

        $item = (new MenuSettings())->items($this->navigation(), site_url('about'))[0];

        $this->assertTrue($item->current);
        $this->assertTrue($item->active);
    }

    /**
     * @return list<array{category: CategoryView, children: list<CategoryView>}>
     */
    private function navigation(): array
    {
        return (new StorefrontCatalog())->navigation(Locales::default());
    }

    /**
     * A category page, by the link the menu gives it (flat or nested URL),
     * else by its nested path (a grandchild is not in the menu).
     */
    private function categoryPage(string $slug): string
    {
        $home = (string) $this->get('/')->response()->getBody();
        $url  = preg_match('#href="([^"]*/c/(?:[a-z0-9-]+/)*' . $slug . ')"#', $home, $m) === 1 ? html_entity_decode($m[1]) : CategoryUrl::for(['home' => $this->home, 'kitchen' => $this->kitchen, 'pans' => $this->pans][$slug]);

        return $this->visit($url);
    }

    private function visit(string $url): string
    {
        $result = $this->get((string) parse_url($url, PHP_URL_PATH));
        $result->assertOK();

        return (string) $result->response()->getBody();
    }

    /**
     * The aria-current attribute of each top link of the desktop menu, by slug.
     *
     * @return array<string, string>
     */
    private function topLinks(string $body): array
    {
        preg_match('#<nav id="site-nav".*?</nav>#s', $body, $nav);
        preg_match_all('#<li class="group/navitem[^>]*>\s*<div class="flex items-center gap-1">\s*<a href="[^"]*/c/(?:[a-z0-9-]+/)*([a-z-]+)"[^>]*?(aria-current="[a-z]+")?>#', $nav[0] ?? '', $m, PREG_SET_ORDER);

        $links = [];

        foreach ($m as $match) {
            $links[$match[1]] = isset($match[2]) ? ' ' . $match[2] : '';
        }

        return $links;
    }

    /**
     * The aria-current attribute of a link in a panel of the desktop menu.
     */
    private function link(string $body, string $slug): string
    {
        preg_match('#<nav id="site-nav".*?</nav>#s', $body, $nav);
        $this->assertSame(1, preg_match('#<a href="[^"]*/c/(?:[a-z0-9-]+/)*' . $slug . '" class="block[^"]*"( aria-current="[a-z]+")?>#', $nav[0] ?? '', $m), $slug);

        return $m[1] ?? '';
    }

    private function category(string $name, ?int $parentId = null): int
    {
        return (new CategoryService())->create(['parent_id' => $parentId], [Locales::default() => ['name' => $name]]);
    }
}
