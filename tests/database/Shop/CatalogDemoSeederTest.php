<?php

declare(strict_types=1);

namespace Tests\Database\Shop;

use CodeIgniter\Config\Factories;
use CodeIgniter\Database\Seeder;
use Config\App;
use Config\Database;
use IgniterShop\Catalog\Services\PriceHistoryService;
use IgniterShop\Shop\Database\Seeds\CatalogDemoSeeder;
use IgniterShop\Testing\DatabaseTestCase;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class CatalogDemoSeederTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        Factories::reset('config');
        parent::tearDown();
    }

    public function testSeedsNothingOutsideDevelopment(): void
    {
        $this->seed(CatalogDemoSeeder::class);

        $this->assertSame(0, $this->db->table('products')->countAllResults());
        $this->assertSame(0, $this->db->table('categories')->countAllResults());
    }

    public function testSeedsTheDemoCatalogOnceWithOmnibusHistory(): void
    {
        $this->enabledSeeder()->run();
        $this->enabledSeeder()->run();

        $this->assertSame(count(CatalogDemoSeeder::CATEGORIES), $this->db->table('categories')->countAllResults());
        $this->assertSame(count(CatalogDemoSeeder::PRODUCTS), $this->db->table('products')->where('status', 'active')->countAllResults());
        $this->assertSame(count(CatalogDemoSeeder::SIZES), $this->db->table('option_values')->countAllResults());
        // The demo catalogue is written in Slovak and English
        $this->seeInDatabase('product_translations', ['locale' => 'en', 'slug' => 'luka-t-shirt']);
        $this->seeInDatabase('product_variants', ['sku' => 'DEMO-TEE-LOGO-XL', 'price_gross' => 1890, 'compare_at_price_gross' => 2290]);

        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'DEMO-MUG']);
        $this->assertSame(1190, (new PriceHistoryService())->lowestPriceBeforeCurrent($variantId));
    }

    /**
     * @param list<string> $supported
     */
    #[DataProvider('provideWritesEveryLanguageOfTheShopAndFindsItsRowsAgain')]
    public function testWritesEveryLanguageOfTheShopAndFindsItsRowsAgain(string $default, array $supported): void
    {
        $app                   = clone config(App::class);
        $app->defaultLocale    = $default;
        $app->supportedLocales = $supported;
        Factories::injectMock('config', App::class, $app);

        $this->enabledSeeder()->run();
        $this->enabledSeeder()->run();

        $this->assertSame(count(CatalogDemoSeeder::CATEGORIES), $this->db->table('categories')->countAllResults());
        $this->assertSame(count(CatalogDemoSeeder::PRODUCTS), $this->db->table('products')->countAllResults());

        foreach ($supported as $locale) {
            $this->assertSame(count(CatalogDemoSeeder::CATEGORIES), $this->db->table('category_translations')->where('locale', $locale)->countAllResults());
            $this->assertSame(count(CatalogDemoSeeder::PRODUCTS), $this->db->table('product_translations')->where('locale', $locale)->countAllResults());
        }

        $this->assertSame(count($supported) * count(CatalogDemoSeeder::CATEGORIES), $this->db->table('category_translations')->countAllResults());
        // A language without demo texts gets the English ones
        $this->seeInDatabase('category_translations', ['locale' => 'de', 'name' => 'T-shirts']);
        $this->seeInDatabase('option_translations', ['locale' => 'de', 'name' => 'Size']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideWritesEveryLanguageOfTheShopAndFindsItsRowsAgain(): iterable
    {
        yield 'English shop' => ['en', ['en', 'sk', 'de']];

        yield 'Slovak shop' => ['sk', ['sk', 'en', 'de']];

        yield 'shop without Slovak' => ['de', ['de', 'en']];
    }

    private function enabledSeeder(): Seeder
    {
        $seeder = new class (config('Database'), Database::connect('tests')) extends CatalogDemoSeeder {
            #[Override]
            protected function enabled(): bool
            {
                return true;
            }
        };

        return $seeder->setSilent(true);
    }
}
