<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\OptionService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Search\Data\IndexHit;
use IgniterShop\Search\Data\SearchFilter;
use IgniterShop\Search\Data\SearchResponse;
use IgniterShop\Search\Libraries\Highlight;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Search\SearchFixtures;

/**
 * The storefront search page, the live results and the category filters,
 * against a FakeEngine and on the database.
 *
 * @internal
 */
final class SearchTest extends DatabaseTestCase
{
    use FeatureTestTrait;
    use SearchFixtures;

    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->products   = new ProductService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        $this->forgetSearch();

        parent::tearDown();
    }

    public function testTheHeaderHasASearchFieldWithLiveResults(): void
    {
        $result = $this->get('/');

        $this->assertInBody($result, 'role="search"');
        $this->assertInBody($result, 'action="' . url_to('search') . '"');
        $this->assertInBody($result, 'hx-get="' . url_to('search-suggest') . '"');
        $this->assertInBody($result, 'hx-trigger="input changed delay:300ms, search"');
        $this->assertInBody($result, 'id="search-suggestions"');
    }

    public function testResultsComeFromTheEngineWithSafeHighlightsAndFacets(): void
    {
        [$tee, , $small, $large, $category] = $this->catalog();
        $fake                               = $this->useFakeSearch()->searchReturns(new SearchResponse(
            [new IndexHit(['product_id' => $tee], [
                'name'              => Highlight::PRE . 'Tričko' . Highlight::POST . ' <img src=x onerror=alert(1)>',
                'short_description' => 'Mäkké ' . Highlight::PRE . 'tričko' . Highlight::POST,
            ])],
            1,
            [
                'category_ids'     => [$category => 1],
                'option_value_ids' => [$small => 1, $large => 1],
            ],
            ['price_min' => ['min' => 2490, 'max' => 2490]],
        ));

        $result = $this->get('search?q=tricko&value[]=' . $small . '&price_min=10&in_stock=1&sort=price_asc');

        $result->assertOK();
        $this->assertInBody($result, '<meta name="robots" content="noindex, follow">');
        $this->assertInBody($result, '<mark>Tričko</mark> &lt;img src=x onerror=alert(1)&gt;');
        $this->assertNotInBody($result, '<img src=x');
        $this->assertInBody($result, 'Mäkké <mark>tričko</mark>');
        $this->assertInBody($result, 'href="' . url_to('shop-product', 'tricko') . '"');
        $this->assertInBody($result, 'Veľkosť');
        $this->assertInBody($result, 'name="value[]" value="' . $small . '" checked');
        $this->assertInBody($result, 'name="category[]" value="' . $category . '"');
        $this->assertInBody($result, 'placeholder="24,90"');
        $this->assertInBody($result, 'id="search-results"');

        $search = $fake->lastQuery();
        $this->assertSame('tricko', $search->text);
        $this->assertSame([
            ['locale', '=', Locales::default()],
            ['option_value_ids', 'in', [$small]],
            ['price_min', '>=', 1000],
            ['in_stock', '=', true],
        ], self::filters($search->filters));
        $this->assertSame(['price_min' => 'asc'], $search->sort);
        $this->assertSame(['name', 'short_description'], $search->highlight);
        $this->assertSame(['category_ids', 'option_value_ids', 'price_min'], $search->facets);

        // The highlight belongs to that hit only: a later listing of the
        // same product shows the plain name (the view renderer is shared).
        $home = $this->get('/');

        $this->assertInBody($home, '>Tričko</a>');
        $this->assertNotInBody($home, '<mark>');
    }

    public function testAnHtmxRequestGetsOnlyTheResults(): void
    {
        [$tee] = $this->catalog();
        $this->useFakeSearch()->searchReturns(new SearchResponse([new IndexHit(['product_id' => $tee], ['name' => 'Tričko'])], 1));

        $fragment = $this->withHeaders(['HX-Request' => 'true'])->get('search?q=tricko');

        $fragment->assertOK();
        $this->assertInBody($fragment, '<div id="search-results"');
        $this->assertNotInBody($fragment, '<html');
        $this->assertNotInBody($fragment, '<h1');

        // A boosted navigation swaps the whole body: it needs the full page.
        // The shared response keeps the Content-Type of an earlier test
        // (robots.txt, sitemap.xml), which BoostBoundary would treat as a
        // download.
        Services::resetSingle('response');
        $boosted = $this->withHeaders(['HX-Request' => 'true', 'HX-Boosted' => 'true', 'HX-Current-URL' => site_url('/')])->get('search?q=tricko');

        $this->assertInBody($boosted, '<html');
        $this->assertInBody($boosted, '<div id="search-results"');

        // So does a plain request.
        $page = $this->withHeaders([])->get('search?q=tricko');

        $this->assertInBody($page, '<html');
        $this->assertInBody($page, '<h1');
        $this->assertInBody($page, '<div id="search-results"');
    }

    public function testLiveResultsAreAFragmentAndWithoutHtmxTheResultsPage(): void
    {
        [$tee] = $this->catalog();
        $fake  = $this->useFakeSearch()->searchReturns(new SearchResponse([new IndexHit(['product_id' => $tee], ['name' => Highlight::PRE . 'Trič' . Highlight::POST . 'ko'])], 1));

        $fragment = $this->withHeaders(['HX-Request' => 'true'])->get('search/suggest?q=tric');

        $fragment->assertOK();
        $this->assertNotInBody($fragment, '<html');
        $this->assertInBody($fragment, '<mark>Trič</mark>ko');
        $this->assertInBody($fragment, lang('Shop.search.showAll'));
        $this->assertSame(6, $fake->lastQuery()->perPage);

        $short = $this->withHeaders(['HX-Request' => 'true'])->get('search/suggest?q=t');
        $this->assertNotInBody($short, '<li');
        $this->assertNotInBody($short, 'rounded border');

        $plain = $this->withHeaders([])->get('search/suggest?q=tric');
        $plain->assertRedirectTo(url_to('search') . '?q=tric');
    }

    public function testWithoutAQueryThePageListsAllTheShopsOwnProducts(): void
    {
        [, , , , $category] = $this->catalog();
        $this->products->setCategories($this->product('Mikina', 'HOOD-RED'), [$category]);
        $business = (new CategoryService())->create(['is_business' => 1], [Locales::default() => ['name' => 'Pre firmy']]);
        $this->products->setCategories($this->product('Reklamné pero', 'PEN-9'), [$business]);
        $this->useDatabaseSearch();

        $result = $this->get('search');

        $result->assertOK();
        $result->assertSee(lang('Shop.search.all'));
        $result->assertDontSee(lang('Shop.search.tooShort', [2]));
        $this->assertInBody($result, 'href="' . url_to('shop-product', 'tricko') . '"');
        $this->assertInBody($result, 'href="' . url_to('shop-product', 'mikina') . '"');
        $this->assertNotInBody($result, url_to('shop-product', 'reklamne-pero'));
        $result->assertSee(lang('Shop.search.count', [2]));

        // Nothing is more relevant without a query: the newest come first
        $body = $this->body($result);
        $this->assertStringNotContainsString('>' . lang('Shop.sort.relevance') . '<', $body);
        $this->assertMatchesRegularExpression('#aria-current="true">' . preg_quote(lang('Shop.sort.newest'), '#') . '<#', $body);
        $this->assertLessThan(strpos($body, url_to('shop-product', 'tricko')), strpos($body, url_to('shop-product', 'mikina')));
    }

    public function testAllProductsTakeTheFacetCountsFromTheEngine(): void
    {
        [, , $small, $large, $category] = $this->catalog();
        $business                       = (new CategoryService())->create(['is_business' => 1], [Locales::default() => ['name' => 'Pre firmy']]);
        $fake                           = $this->useFakeSearch()->searchReturns(new SearchResponse(
            [],
            0,
            ['category_ids' => [$category => 1], 'option_value_ids' => [$small => 1, $large => 1]],
            ['price_min' => ['min' => 2490, 'max' => 2490]],
        ));

        $result = $this->get('search?value[]=' . $small);

        // The list comes from the database, the counts from the engine
        $this->assertInBody($result, 'href="' . url_to('shop-product', 'tricko') . '"');
        $this->assertInBody($result, 'name="value[]" value="' . $small . '" checked');
        $this->assertInBody($result, 'name="category[]" value="' . $category . '"');

        $search = $fake->lastQuery();
        $this->assertSame('', $search->text);
        $this->assertSame(0, $search->perPage);
        $this->assertSame([
            ['locale', '=', Locales::default()],
            ['option_value_ids', 'in', [$small]],
            ['category_ids', 'in', [$category]],
        ], self::filters($search->filters));
        $this->assertNotContains($business, $search->filters[2]->value);
    }

    public function testATooShortQueryDoesNotSearch(): void
    {
        $fake = $this->useFakeSearch();

        $result = $this->get('search?q=a');

        $result->assertOK();
        $result->assertSee(lang('Shop.search.tooShort', [2]));
        $this->assertSame([], $fake->searches);
    }

    public function testDisabledSearchFallsBackToTheDatabase(): void
    {
        $this->catalog();
        $this->product('Mikina', 'HOOD-RED');
        $fake = $this->useFakeSearch(false);

        // Each request replaces the shared response: check it before the next.
        $byName = $this->get('search?q=trič');

        $byName->assertOK();
        $this->assertInBody($byName, 'href="' . url_to('shop-product', 'tricko') . '"');
        $this->assertNotInBody($byName, url_to('shop-product', 'mikina'));
        $this->assertNotInBody($byName, 'name="value[]"');

        $bySku = $this->get('search?q=hood');

        $this->assertInBody($bySku, 'href="' . url_to('shop-product', 'mikina') . '"');
        $this->assertSame([], $fake->searches);
    }

    public function testTheDatabaseEngineSearchesNamesAndSkus(): void
    {
        $this->catalog();
        $this->product('Mikina', 'HOOD-RED');
        $this->useDatabaseSearch();

        $byName = $this->get('search?q=trič');

        $byName->assertOK();
        $this->assertInBody($byName, 'href="' . url_to('shop-product', 'tricko') . '"');
        $this->assertNotInBody($byName, url_to('shop-product', 'mikina'));

        $bySku = $this->get('search?q=hood');

        $this->assertInBody($bySku, 'href="' . url_to('shop-product', 'mikina') . '"');
        $this->assertNotInBody($bySku, url_to('shop-product', 'tricko'));

        $suggest = $this->withHeaders(['HX-Request' => 'true'])->get('search/suggest?q=trič');

        $this->assertInBody($suggest, 'Tričko');
        $this->assertNotInBody($suggest, '<mark>');
    }

    public function testAnUnavailableEngineFallsBackToTheDatabase(): void
    {
        $this->catalog();
        $fake = $this->useFakeSearch()->down();

        $result = $this->get('search?q=tričko');

        $result->assertOK();
        $this->assertInBody($result, 'href="' . url_to('shop-product', 'tricko') . '"');
        $this->assertSame([], $fake->searches);
    }

    public function testCategoryFiltersUseTheDatabaseListAndEngineCounts(): void
    {
        [, , $small, $large, $category] = $this->catalog();
        $fake                           = $this->useFakeSearch()->searchReturns(new SearchResponse(
            [],
            1,
            ['option_value_ids' => [$small => 1, $large => 1]],
            ['price_min' => ['min' => 2490, 'max' => 2490]],
        ));

        $result = $this->get('c/tricka?value[]=' . $large);

        $result->assertOK();
        $this->assertInBody($result, 'href="' . url_to('shop-category', 'tricka') . '"');
        $this->assertInBody($result, 'name="value[]" value="' . $large . '" checked');
        $this->assertInBody($result, 'data-facet-count>(1)<');
        // The group's dropdown says how many values are ticked, the chip removes one (it labels its checkbox)
        $this->assertInBody($result, 'data-facet-selected>(1)<');
        $this->assertInBody($result, 'data-active-filters');
        $this->assertMatchesRegularExpression('#<label for="([^"]+)"[^>]*title="[^"]*">\s*L <span aria-hidden="true">×</span>#u', $this->body($result));
        $this->assertInBody($result, 'href="' . url_to('shop-product', 'tricko') . '"');
        $this->assertSame([
            ['locale', '=', Locales::default()],
            ['category_ids', '=', $category],
            ['option_value_ids', 'in', [$large]],
        ], self::filters($fake->lastQuery()->filters));
        $this->assertSame(0, $fake->lastQuery()->perPage);
    }

    public function testCategoryFiltersWorkOnTheDatabaseAlone(): void
    {
        [, , $small, , $category] = $this->catalog();
        $other                    = $this->product('Tielko', 'TANK-1', 9900);
        $this->products->setCategories($other, [$category]);
        $this->useFakeSearch(false);

        $all = $this->get('c/tricka');

        $this->assertInBody($all, url_to('shop-product', 'tielko'));
        $this->assertInBody($all, 'name="value[]" value="' . $small . '"');
        $this->assertNotInBody($all, 'data-facet-count');

        $cheap = $this->get('c/tricka?price_max=50');

        $this->assertInBody($cheap, url_to('shop-product', 'tricko'));
        $this->assertNotInBody($cheap, url_to('shop-product', 'tielko'));

        $filtered = $this->withHeaders(['HX-Request' => 'true'])->get('c/tricka?value[]=' . $small);

        $this->assertInBody($filtered, '<div id="category-results"');
        $this->assertNotInBody($filtered, '<html');
        $this->assertInBody($filtered, url_to('shop-product', 'tricko'));
        $this->assertNotInBody($filtered, url_to('shop-product', 'tielko'));
    }

    /**
     * A T-shirt in sizes S and L in the category "Tričká".
     *
     * @return array{int, int, int, int, int} product, size option, S, L, category
     */
    private function catalog(): array
    {
        $options  = new OptionService();
        $size     = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť'], Locales::second() => ['name' => 'Size']]);
        $small    = $options->createValue($size, ['code' => 's', 'position' => 1], [Locales::default() => ['name' => 'S']]);
        $large    = $options->createValue($size, ['code' => 'l', 'position' => 2], [Locales::default() => ['name' => 'L']]);
        $category = (new CategoryService())->create(['parent_id' => null], [Locales::default() => ['name' => 'Tričká'], Locales::second() => ['name' => 'T-shirts']]);

        $tee     = $this->product('Tričko', 'TEE-S', 2490, 'Mäkké tričko');
        $variant = $this->products->addVariant($tee, ['sku' => 'TEE-L', 'price_gross' => 2490, 'track_stock' => 0]);
        $this->products->setCategories($tee, [$category]);
        $this->db->table('variant_option_values')->insertBatch([
            ['variant_id' => (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE-S']), 'option_value_id' => $small],
            ['variant_id' => $variant, 'option_value_id' => $large],
        ]);

        return [$tee, $size, $small, $large, $category];
    }

    private function product(string $name, string $sku, int $price = 1000, string $short = ''): int
    {
        return $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => $name, 'short_description' => $short]],
            ['sku' => $sku, 'price_gross' => $price, 'track_stock' => 0],
        );
    }

    /**
     * @param list<SearchFilter> $filters
     *
     * @return list<array{string, string, mixed}> attribute, operator, value
     */
    private static function filters(array $filters): array
    {
        return array_map(static fn (SearchFilter $filter): array => [$filter->attribute, $filter->operator->value, $filter->value], $filters);
    }

    private function body(TestResponse $result): string
    {
        return (string) $result->response()->getBody();
    }

    private function assertInBody(TestResponse $result, string $needle): void
    {
        $this->assertStringContainsString($needle, $this->body($result));
    }

    private function assertNotInBody(TestResponse $result, string $needle): void
    {
        $this->assertStringNotContainsString($needle, $this->body($result));
    }
}
