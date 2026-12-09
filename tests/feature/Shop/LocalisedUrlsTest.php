<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * The shop's default language has no URL prefix; every other language it
 * runs in lives under /<locale>/ (ShopLocales, LocalisedRoutes).
 *
 * @internal
 */
final class LocalisedUrlsTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected $seed = TaxRatesSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $category   = (new CategoryService())->create(['is_active' => 1], [Locales::default() => ['name' => 'Doplnky'], Locales::second() => ['name' => 'Accessories']]);
        $products   = new ProductService();
        $productId  = $products->create(
            ['tax_class_id' => $taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Taška'], Locales::second() => ['name' => 'Tote bag']],
            ['sku' => 'BAG-1', 'price_gross' => 1990, 'track_stock' => 1, 'stock_on_hand' => 5],
        );
        $products->setCategories($productId, [$category]);
    }

    public function testTheDefaultLanguageHasNoPrefix(): void
    {
        $page = $this->get('p/taska');

        $page->assertOK();
        $this->assertStringContainsString('<html lang="' . Locales::default() . '">', $this->body($page));
    }

    public function testAnotherLanguageLivesUnderItsPrefixAndLinksStayInIt(): void
    {
        $page = $this->get(Locales::second() . '/p/tote-bag');

        $page->assertOK();
        $body = $this->body($page);
        $this->assertStringContainsString('<html lang="' . Locales::second() . '">', $body);
        // Links of the page lead to the English pages (route_to follows the page's language)
        $this->assertStringContainsString('href="' . site_url(Locales::second() . '/cart') . '"', $body);
        $this->assertStringContainsString('href="' . site_url(Locales::second() . '/c/accessories') . '"', $body);
        $this->assertStringNotContainsString('href="' . site_url('cart') . '"', $body);

        $this->get(Locales::second() . '/')->assertOK();
        $this->get(Locales::second() . '/cart')->assertOK();
        $this->get(Locales::second() . '/c/accessories')->assertOK();
    }

    public function testTheSwitcherLinksToTheSamePageInTheOtherLanguage(): void
    {
        // A product: its own slug in each language
        $product = $this->body($this->get('p/taska'));
        $this->assertMatchesRegularExpression('#data-language-switcher.*?href="' . preg_quote(site_url(Locales::second() . '/p/tote-bag'), '#') . '"#s', $product);

        // The cart: the same route under the other prefix
        $cart = $this->body($this->get(Locales::second() . '/cart'));
        $this->assertMatchesRegularExpression('#data-language-switcher.*?href="' . preg_quote(site_url('cart'), '#') . '"#s', $cart);
        // The language of the page is marked as the current one
        $this->assertMatchesRegularExpression('#href="' . preg_quote(site_url(Locales::second() . '/cart'), '#') . '" hreflang="' . Locales::second() . '"[^>]*\\s+aria-current="true"#s', $cart);
    }

    public function testALanguageThatIsNotSwitchedOnHasNoPages(): void
    {
        setting('Languages.enabled', []);

        $this->expectException(PageNotFoundException::class);
        $this->get(Locales::second() . '/cart');
    }

    public function testTheDefaultLanguageIsNeverPrefixed(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get(Locales::default() . '/cart');
    }

    public function testOneLanguageMeansNoSwitcher(): void
    {
        setting('Languages.enabled', []);

        $this->assertStringNotContainsString('data-language-switcher', $this->body($this->get('p/taska')));
    }

    public function testTheAccountIsGuardedInEveryLanguage(): void
    {
        // Not signed in: the English account page sends to the login like the default one
        $this->get('account')->assertRedirect();
        $this->get(Locales::second() . '/account')->assertRedirect();
    }

    private function body(TestResponse $result): string
    {
        return (string) $result->response()->getBody();
    }
}
