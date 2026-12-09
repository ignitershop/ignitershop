<?php

declare(strict_types=1);

namespace Tests\Database\Tax;

use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Tax\Data\TaxClassSummary;
use IgniterShop\Tax\Entities\TaxClass;
use IgniterShop\Tax\Exceptions\TaxClassValidationException;
use IgniterShop\Tax\Libraries\TaxClassUsage;
use IgniterShop\Tax\Models\TaxClassModel;
use IgniterShop\Tax\Services\TaxClassAdmin;
use IgniterShop\Tax\Services\TaxService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * The service behind the tax classes screen, and what the rest of the
 * platform reads from it: 23 / 19 / 5 % since 2025-01-01, "today" pinned
 * to 2026-12-05.
 *
 * @internal
 */
final class TaxClassAdminTest extends DatabaseTestCase
{
    private const string TODAY = '2026-12-05';

    protected $seed = TaxRatesSeeder::class;
    private TaxClassAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Time::setTestNow(self::TODAY . ' 12:00:00', 'Europe/Bratislava');
        $this->admin = new TaxClassAdmin();
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testClassesAreListedWithTheRateInForceAndWhatIsPlanned(): void
    {
        $this->admin->changeRate($this->class('reduced'), '17', '2027-07-01');

        $classes = $this->admin->all();

        $this->assertSame(['standard', 'reduced', 'super_reduced'], array_column($classes, 'code'));
        $this->assertSame('23.00', $classes[0]->current?->rate);
        $this->assertSame([], $classes[0]->upcoming);
        $this->assertSame('19.00', $classes[1]->current?->rate);
        $this->assertSame(['17.00'], array_map(static fn (TaxClass $period): string => $period->rate, $classes[1]->upcoming));
        $this->assertSame(lang('Tax.classes.reduced'), $classes[1]->label);
        $this->assertFalse($this->admin->everyRateIsZero());
    }

    public function testAChainOfChangesNeverOverlapsAndEveryDayHasOneRate(): void
    {
        $this->admin->changeRate($this->class('standard'), '25', '2027-07-01');
        $this->admin->changeRate($this->class('standard'), '24', '2027-01-01');
        $this->admin->changeRate($this->class('standard'), '26', '2028-01-01');
        $this->admin->changeRate($this->class('standard'), '20', self::TODAY);

        $class = $this->class('standard');

        $this->assertFalse($class->schedule->hasOverlap());
        $this->assertSame(
            [
                ['23.00', '2025-01-01', '2026-12-04'],
                ['20.00', '2026-12-05', '2026-12-31'],
                ['24.00', '2027-01-01', '2027-06-30'],
                ['25.00', '2027-07-01', '2027-12-31'],
                ['26.00', '2028-01-01', null],
            ],
            array_map(static fn (TaxClass $period): array => [$period->rate, $period->valid_from, $period->valid_to], $class->schedule->periods()),
        );

        $tax = new TaxService();

        foreach (['2026-12-04' => '23.00', self::TODAY => '20.00', '2027-06-30' => '24.00', '2027-12-31' => '25.00', '2030-01-01' => '26.00'] as $day => $rate) {
            $this->assertSame($rate, $tax->inForce('standard', $day)->rate, $day);
        }

        // The rate that started today is history already.
        $todayId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard', 'valid_from' => self::TODAY]);

        $this->expectException(TaxClassValidationException::class);
        $this->admin->correctRate($class, $todayId, '21', '2026-12-10');
    }

    public function testAChoiceOfTaxClassOffersEachClassOnceWithTheRateInForce(): void
    {
        $classes  = model(TaxClassModel::class, false);
        $standard = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);

        $this->admin->changeRate($this->class('standard'), '25', '2027-01-01');
        $planned = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard', 'valid_from' => '2027-01-01']);

        $offered = $classes->offered();

        $this->assertSame(['standard', 'reduced', 'super_reduced'], array_map(static fn (TaxClass $class): string => $class->code, $offered));
        $this->assertSame($standard, $offered[0]->id);
        $this->assertSame($standard, $classes->offeredId($planned));
        $this->assertNull($classes->offeredId(999_999));

        // Once the planned rate is in force, it is the one offered, also
        // for a product that points at the row before it.
        $this->assertSame($planned, $classes->offered('2027-01-01')[0]->id);
        $this->assertSame($planned, $classes->offeredId($standard, '2027-02-01'));

        // A class whose rates are all over is still offered, by its last one.
        $this->db->table('tax_classes')->where('code', 'super_reduced')->update(['valid_to' => '2025-12-31']);
        $this->assertContains('super_reduced', array_map(static fn (TaxClass $class): string => $class->code, $classes->offered()));
    }

    public function testNameOfAClassFallsBackFromTheLanguageToTheSeededKeyToTheDefaultLanguage(): void
    {
        $code  = $this->admin->create(['rate' => '10'], [Locales::default() => 'Knihy']);
        $class = $this->class($code)->first();

        $this->assertSame('knihy', $code);
        $this->assertSame('Knihy', $class->getLabel(Locales::default()));
        $this->assertSame('Knihy', $class->getLabel(Locales::second()));
        $this->assertSame('', $class->nameIn(Locales::second()));

        $this->admin->rename($this->class($code), [Locales::default() => 'Knihy', Locales::second() => 'Books']);
        $this->assertSame('Books', $this->class($code)->first()->getLabel(Locales::second()));

        $seeded = $this->class('standard')->first();
        $this->assertSame(lang('Tax.classes.standard', [], Locales::second()), $seeded->getLabel(Locales::second()));
        $this->assertSame(lang('Tax.classes.standard', [], Locales::default()), $seeded->nameIn(Locales::default()));

        // A name that only looks like a path is never looked up as a language key.
        $odd = new TaxClass(['code' => 'odd', 'name' => '../../Secrets.key', 'rate' => '1.00', 'valid_from' => '2020-01-01']);
        $this->assertNull($odd->seededName(Locales::default()));
        $this->assertSame('../../Secrets.key', $odd->withNames([])->getLabel(Locales::default()));
    }

    public function testRateIsShownWithoutTrailingZerosInTheLanguageOfTheReader(): void
    {
        $class = new TaxClass(['code' => 'x', 'name' => 'X', 'rate' => '5.50', 'valid_from' => '2020-01-01']);

        $this->assertSame('5,5', $class->rateLabel('sk'));
        $this->assertSame('5.5', $class->rateLabel('en'));
        $this->assertSame('23', (new TaxClass(['rate' => '23.00']))->rateLabel('sk'));
        $this->assertSame('0', (new TaxClass(['rate' => '0.00']))->rateLabel('sk'));
        $this->assertSame('100', (new TaxClass(['rate' => '100.00']))->rateLabel('en'));
        $this->assertSame('0,07', (new TaxClass(['rate' => '0.07']))->rateLabel('sk'));
    }

    public function testUsageCountsEveryRowThatPointsAtAClass(): void
    {
        $usage      = new TaxClassUsage();
        $standardId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $reducedId  = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'reduced']);

        $this->assertContains(['table' => 'products', 'column' => 'tax_class_id'], $usage->references());
        $this->assertSame(0, $usage->count([$standardId, $reducedId]));
        $this->assertSame(0, $usage->count([]));

        $products  = new ProductService();
        $productId = $products->create(['tax_class_id' => $standardId], [Locales::default() => ['name' => 'Hrnček']], ['sku' => 'MUG-1', 'price_gross' => 1000]);
        $products->create(['tax_class_id' => $standardId], [Locales::default() => ['name' => 'Tanier']], ['sku' => 'PLATE-1', 'price_gross' => 1000]);

        $this->assertSame(2, $usage->count([$standardId, $reducedId]));
        $this->assertSame(0, $usage->count([$reducedId]));
        $this->assertNull($this->admin->deleteBlocker($this->class('reduced')));

        // An archived product still points at its class.
        $this->db->table('products')->where('id', $productId)->update(['deleted_at' => '2026-12-01 00:00:00']);
        $this->assertSame(2, $usage->count([$standardId]));
    }

    public function testPlannedRateAProductPointsAtIsNotRemoved(): void
    {
        $this->admin->changeRate($this->class('reduced'), '17', '2027-07-01');
        $plannedId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'reduced', 'valid_from' => '2027-07-01']);
        (new ProductService())->create(['tax_class_id' => $plannedId], [Locales::default() => ['name' => 'Kniha']], ['sku' => 'BOOK-1', 'price_gross' => 1000]);

        try {
            $this->admin->removeRate($this->class('reduced'), $plannedId);
            $this->fail('The planned rate was removed.');
        } catch (TaxClassValidationException $e) {
            $this->assertSame(['class' => lang('Tax.admin.validation.periodInUse')], $e->getErrors());
        }

        $this->seeInDatabase('tax_classes', ['id' => $plannedId]);
        $this->seeInDatabase('tax_classes', ['code' => 'reduced', 'rate' => '19.00', 'valid_to' => '2027-06-30']);
    }

    public function testEveryRateIsZeroInANewShopWithoutACountryPack(): void
    {
        $this->db->table('tax_classes')->emptyTable();
        $this->assertTrue($this->admin->everyRateIsZero());

        $this->db->table('tax_classes')->insert(['code' => 'standard', 'name' => 'Tax.classes.standard', 'rate' => '0.00', 'valid_from' => '2000-01-01']);
        $this->assertTrue($this->admin->everyRateIsZero());

        // A rate planned for later does not count yet.
        $this->admin->changeRate($this->class('standard'), '20', '2027-01-01');
        $this->assertTrue($this->admin->everyRateIsZero());

        Time::setTestNow('2027-01-01 08:00:00', 'Europe/Bratislava');
        $this->assertFalse($this->admin->everyRateIsZero());
    }

    private function class(string $code): TaxClassSummary
    {
        $class = $this->admin->find($code);
        $this->assertInstanceOf(TaxClassSummary::class, $class);

        return $class;
    }
}
