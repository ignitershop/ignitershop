<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Shop\Services\MenuSettings;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\CategoryView;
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
        $body = $this->page('c/kitchen');

        $this->assertSame(['home' => ' aria-current="true"', 'garden' => ''], $this->topLinks($body));
        $this->assertSame(' aria-current="page"', $this->link($body, 'kitchen'));
        // The visual active style on the section, none on the unrelated item
        $this->assertMatchesRegularExpression('#/c/home"\s+class="[^"]*flex-1 lg:border-b-\[3px\]#', $body);
        $this->assertDoesNotMatchRegularExpression('#/c/garden"\s+class="[^"]*lg:border-b-\[3px\]#', $body);
    }

    public function testTheCategoryPageItselfIsTheCurrentPage(): void
    {
        $body = $this->page('c/home');

        $this->assertSame(' aria-current="page"', $this->topLinks($body)['home']);
        $this->assertSame('', $this->topLinks($body)['garden']);
    }

    public function testATopItemIsActiveOnAGrandchildPageNotListedInThePanel(): void
    {
        $body = $this->page('c/pans');

        $this->assertSame(' aria-current="true"', $this->topLinks($body)['home']);
        $this->assertSame('', $this->topLinks($body)['garden']);
        // The panel lists the subcategories only: Kitchen is the section of Pans
        $this->assertSame(' aria-current="true"', $this->link($body, 'kitchen'));
    }

    public function testATopItemIsActiveOnAProductPageInTheSubtree(): void
    {
        $body = $this->page('p/wok');

        $this->assertSame(' aria-current="true"', $this->topLinks($body)['home']);
        $this->assertSame('', $this->topLinks($body)['garden']);
    }

    public function testTheMobileMenuMarksTheSectionToo(): void
    {
        $body   = $this->page('c/kitchen');
        $mobile = substr($body, (int) strpos($body, 'id="site-menu"'));

        $this->assertMatchesRegularExpression('#<a href="[^"]*/c/home"[^>]*text-accent-ink[^>]*aria-current="true"#', $mobile);
        $this->assertMatchesRegularExpression('#<a href="[^"]*/c/kitchen"[^>]*aria-current="page"#', $mobile);
        $this->assertDoesNotMatchRegularExpression('#<a href="[^"]*/c/garden"[^>]*aria-current#', $mobile);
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

    private function page(string $path): string
    {
        $result = $this->get($path);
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
        preg_match_all('#<li class="group/navitem[^>]*>\s*<div class="flex items-center gap-1">\s*<a href="[^"]*/c/([a-z-]+)"[^>]*?(aria-current="[a-z]+")?>#', $nav[0] ?? '', $m, PREG_SET_ORDER);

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
        $this->assertSame(1, preg_match('#<a href="[^"]*/c/' . $slug . '" class="block[^"]*"( aria-current="[a-z]+")?>#', $nav[0] ?? '', $m), $slug);

        return $m[1] ?? '';
    }

    private function category(string $name, ?int $parentId = null): int
    {
        return (new CategoryService())->create(['parent_id' => $parentId], [Locales::default() => ['name' => $name]]);
    }
}
