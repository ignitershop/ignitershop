<?php

declare(strict_types=1);

namespace Tests\Database\Languages;

use IgniterShop\Catalog\Libraries\CategoryCoverage;
use IgniterShop\Catalog\Libraries\ProductCoverage;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Languages\Services\ShopLanguages;
use IgniterShop\Languages\Services\TranslationCoverage;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class ShopLanguagesTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;

    /**
     * A fresh shop: the default language only.
     *
     * @var list<string>
     */
    protected ?array $shopLanguages = [];

    public function testOnlyTheDefaultLanguageUntilAnotherIsSwitchedOn(): void
    {
        $languages = new ShopLanguages();

        $this->assertSame(Locales::default(), $languages->default());
        $this->assertSame([Locales::default(), Locales::second()], $languages->available());
        $this->assertSame([Locales::default()], $languages->enabled());
        $this->assertSame([], $languages->additional());
        $this->assertFalse($languages->isEnabled(Locales::second()));
    }

    public function testEnableKeepsKnownLanguagesBesidesTheDefault(): void
    {
        $languages = new ShopLanguages();

        $languages->enable([Locales::second(), Locales::default(), 'xx']);

        $this->assertSame([Locales::second()], setting('Languages.enabled'));
        $this->assertSame([Locales::default(), Locales::second()], $languages->enabled());
        $this->assertTrue($languages->isEnabled(Locales::second()));

        $languages->enable([]);

        $this->assertSame([Locales::default()], $languages->enabled());
    }

    public function testSavingTheLanguagesIsAudited(): void
    {
        (new ShopLanguages())->enable([Locales::second()]);

        $log = $this->db->table('audit_logs')->where('action', 'settings.updated')->get()->getRowArray();

        $this->assertIsArray($log);
        $this->assertSame(['Languages.enabled' => ['from' => '', 'to' => Locales::second()]], self::sortedKeys((array) json_decode((string) $log['changes'], true)));
    }

    public function testCoverageCountsRecordsWithoutATranslation(): void
    {
        $categories = new CategoryService();
        $categories->create([], [Locales::default() => ['name' => 'Čiapky'], Locales::second() => ['name' => 'Hats']]);
        $categories->create([], [Locales::default() => ['name' => 'Šály']]);
        $categories->create([], [Locales::default() => ['name' => 'Rukavice']]);

        $missing = (new CategoryCoverage())->missing(Locales::second());

        $this->assertCount(1, $missing);
        $this->assertSame(lang('Catalog.coverage.categories'), $missing[0]->label);
        $this->assertSame(2, $missing[0]->count);
        $this->assertSame(3, $missing[0]->total);
        $this->assertSame(url_to('admin-catalog-categories'), $missing[0]->url);

        // Complete: nothing to report
        $this->assertSame([], (new CategoryCoverage())->missing(Locales::default()));
    }

    public function testArchivedProductsNeedNoTranslation(): void
    {
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $this->db->table('products')->insert(['tax_class_id' => $taxClassId, 'status' => 'active']);
        $this->db->table('products')->insert(['tax_class_id' => $taxClassId, 'status' => 'archived', 'deleted_at' => date('Y-m-d H:i:s')]);

        $missing = (new ProductCoverage())->missing(Locales::second());

        $this->assertSame(1, $missing[0]->count);
        $this->assertSame(1, $missing[0]->total);
        $this->assertSame(url_to('admin-catalog-products') . '?missing=' . Locales::second(), $missing[0]->url);
    }

    public function testTheOverviewCoversTheEnabledLanguagesOnly(): void
    {
        (new CategoryService())->create([], [Locales::default() => ['name' => 'Čiapky']]);
        $coverage = new TranslationCoverage([new CategoryCoverage()]);
        $this->assertCount(0, $coverage->enabled());

        (new ShopLanguages())->enable([Locales::second()]);

        $missing = $coverage->missing(Locales::second());
        $this->assertSame([Locales::second()], array_keys($coverage->enabled()));
        $this->assertSame(1, $missing[0]->count);
    }
}
