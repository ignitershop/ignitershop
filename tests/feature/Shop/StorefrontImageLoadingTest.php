<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Search\Data\IndexHit;
use IgniterShop\Search\Data\SearchResponse;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Search\SearchFixtures;

/**
 * What the storefront tells the browser about its photos: the width a
 * product card has in each place (`sizes`) and which hero slides load
 * with the page.
 *
 * @internal
 */
final class StorefrontImageLoadingTest extends DatabaseTestCase
{
    use FeatureTestTrait;
    use SearchFixtures;

    private const string GRID_SIZES   = '(min-width: 1280px) 380px, (min-width: 1024px) calc(33vw - 32px), 50vw';
    private const string SEARCH_SIZES = '(min-width: 1024px) 320px, 50vw';
    private const string RAIL_SIZES   = '(min-width: 2200px) 370px, (min-width: 1024px) 280px, (min-width: 640px) 44vw, 78vw';

    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();
        Services::resetSingle('settings');

        $this->products   = new ProductService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');
        $this->forgetSearch();

        parent::tearDown();
    }

    public function testCardsInTheCategoryGridSizeThePhotoForTwoColumns(): void
    {
        $this->useFakeSearch(false);
        $category = (new CategoryService())->create(['parent_id' => null], [Locales::default() => ['name' => 'Hrnčeky']]);
        $this->products->setCategories($this->productWithImage('Mug', 'MUG-1', 'a1'), [$category]);
        $slug = (string) $this->grabFromDatabase('category_translations', 'slug', ['category_id' => $category, 'locale' => Locales::default()]);

        $body = $this->body('c/' . $slug);

        $grid = preg_match('#<ul class="grid grid-cols-2.*?</ul>#s', $body, $match) === 1 ? $match[0] : '';

        $this->assertNotSame('', $grid);
        $this->assertSame(2, substr_count($grid, 'sizes="' . self::GRID_SIZES . '"'), 'the WebP source and the img');
        $this->assertStringNotContainsString('100vw', $grid);
    }

    public function testCardsInTheHomeRailSizeThePhotoForTheRail(): void
    {
        $this->productWithImage('Mug', 'MUG-1', 'a1');

        $body = $this->body('/');
        $rail = preg_match('#<ul id="home-newest-rail".*?</ul>#s', $body, $match) === 1 ? $match[0] : '';

        $this->assertSame(2, substr_count($rail, 'sizes="' . self::RAIL_SIZES . '"'));
        $this->assertStringNotContainsString('sizes="' . self::GRID_SIZES . '"', $rail);
    }

    public function testOnlyTheFirstHeroSlideLoadsWithThePage(): void
    {
        foreach (['a1' => 'One', 'b2' => 'Two', 'c3' => 'Three'] as $dir => $name) {
            $this->productWithImage($name, 'SKU-' . $dir, $dir);
        }

        $slides = $this->heroSlides($this->body('/'));
        $this->assertCount(3, $slides);

        // The first one: real src and srcset, high priority, not lazy
        $this->assertStringContainsString(' src="', $slides[0]);
        $this->assertStringContainsString(' srcset="', $slides[0]);
        $this->assertStringContainsString('fetchpriority="high"', $slides[0]);
        $this->assertStringNotContainsString('data-src', $slides[0]);

        // The others wait for heroSlides: nothing the browser would fetch
        foreach ([1, 2] as $index) {
            $this->assertDoesNotMatchRegularExpression('# (src|srcset)="#', $slides[$index], 'slide ' . $index);
            $this->assertStringContainsString('data-src="', $slides[$index]);
            $this->assertStringContainsString('data-srcset="', $slides[$index]);
            $this->assertStringNotContainsString('fetchpriority', $slides[$index]);
            // Without JavaScript they stay invisible and out of the tab order
            $this->assertStringContainsString('data-active="false"', $slides[$index]);
            $this->assertStringContainsString('aria-hidden="true" tabindex="-1"', $slides[$index]);
        }
    }

    public function testCardsInTheSearchGridSizeThePhotoForTheNarrowerColumn(): void
    {
        $id = $this->productWithImage('Mug', 'MUG-1', 'a1');
        $this->useFakeSearch()->searchReturns(new SearchResponse([new IndexHit(['product_id' => $id], ['name' => 'Mug'])], 1));

        $body = $this->body('search?q=mug');
        $grid = preg_match('#<ul class="mt-3 grid grid-cols-2.*?</ul>#s', $body, $match) === 1 ? $match[0] : '';

        $this->assertNotSame('', $grid);
        $this->assertSame(2, substr_count($grid, 'sizes="' . self::SEARCH_SIZES . '"'));
    }

    public function testHeroPhotosFromTheSettingsWaitExceptTheFirst(): void
    {
        $files = [FCPATH . 'hero-test-1.png', FCPATH . 'hero-test-2.png'];

        try {
            foreach ($files as $file) {
                file_put_contents($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAHnOcQAAAAABJRU5ErkJggg==', true));
            }
            setting()->set('Home.heroImage1', 'hero-test-1.png');
            setting()->set('Home.heroImage2', 'hero-test-2.png');

            $slides = $this->heroSlides($this->body('/'));
        } finally {
            array_map(static fn (string $file): bool => is_file($file) && unlink($file), $files);
        }

        $this->assertCount(2, $slides);
        $this->assertStringContainsString(' src="' . esc(base_url('hero-test-1.png'), 'attr') . '"', $slides[0]);
        $this->assertStringContainsString('fetchpriority="high"', $slides[0]);
        $this->assertDoesNotMatchRegularExpression('# src="#', $slides[1]);
        $this->assertStringContainsString('data-src="' . esc(base_url('hero-test-2.png'), 'attr') . '"', $slides[1]);
        $this->assertStringContainsString('loading="lazy"', $slides[1]);
    }

    /**
     * @return list<string> the markup of each hero slide
     */
    private function heroSlides(string $body): array
    {
        preg_match('#data-hero-slides>(.*?)<div class="mt-4 flex#s', $body, $section);
        $parts = preg_split('#(?=<(?:a|div) class="hero-slide )#', $section[1] ?? '');

        return array_values(array_filter(array_map(strval(...), $parts ?: []), static fn (string $part): bool => str_contains($part, 'data-slide=')));
    }

    private function productWithImage(string $name, string $sku, string $dir): int
    {
        $id = $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => $name]],
            ['sku' => $sku, 'price_gross' => 2490, 'stock_on_hand' => 5],
        );
        $this->db->table('product_images')->insert([
            'product_id' => $id,
            'path'       => $dir . '/' . $dir . str_repeat('0', 30),
            'alt'        => $name,
            'width'      => 1280,
            'height'     => 1280,
            'has_webp'   => 1,
            'position'   => 0,
        ]);

        return $id;
    }

    private function body(string $uri): string
    {
        $result = $this->get($uri);
        $result->assertOK();

        return (string) $result->response()->getBody();
    }
}
