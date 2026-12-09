<?php

declare(strict_types=1);

namespace Tests\Database\Tax;

use CodeIgniter\I18n\Time;
use IgniterShop\Tax\Database\Seeds\TaxClassSeeder;
use IgniterShop\Tax\Exceptions\TaxException;
use IgniterShop\Tax\Models\TaxClassModel;
use IgniterShop\Tax\Services\TaxService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Tax\ChangedRatesSeeder;

/**
 * @internal
 */
final class TaxServiceTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private TaxService $tax;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tax = new TaxService(new TaxClassModel());
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testDefaultSeederCreatesOneZeroRateClassInAnEmptyShop(): void
    {
        $this->db->table('tax_classes')->emptyTable();

        $this->seed(TaxClassSeeder::class);
        $this->seed(TaxClassSeeder::class);

        $this->seeNumRecords(1, 'tax_classes', []);
        $this->seeInDatabase('tax_classes', ['code' => TaxClassSeeder::STANDARD, 'rate' => '0.00', 'valid_to' => null]);
        $this->assertSame('0.00', $this->tax->inForce(TaxClassSeeder::STANDARD)->rate);
    }

    public function testDefaultSeederLeavesAShopWithTaxClassesAlone(): void
    {
        $this->seed(TaxClassSeeder::class);

        $this->seeNumRecords(3, 'tax_classes', []);
        $this->dontSeeInDatabase('tax_classes', ['rate' => '0.00']);
    }

    public function testSeederCreatesTheRatesOfItsSubclass(): void
    {
        $this->seeInDatabase('tax_classes', ['code' => 'standard', 'rate' => '23.00', 'valid_from' => '2025-01-01', 'valid_to' => null]);
        $this->seeInDatabase('tax_classes', ['code' => 'reduced', 'rate' => '19.00', 'valid_from' => '2025-01-01']);
        $this->seeInDatabase('tax_classes', ['code' => 'super_reduced', 'rate' => '5.00', 'valid_from' => '2025-01-01']);
    }

    public function testSeederIsIdempotentAndKeepsEditedRates(): void
    {
        $this->db->table('tax_classes')->where('code', 'reduced')->update(['rate' => '18.00']);

        $this->seed(TaxRatesSeeder::class);

        $this->seeNumRecords(3, 'tax_classes', []);
        $this->seeInDatabase('tax_classes', ['code' => 'reduced', 'rate' => '18.00']);
    }

    public function testSeederEndsTheRateBeforeALaterOneOfTheClass(): void
    {
        $this->seed(ChangedRatesSeeder::class);
        $this->seed(ChangedRatesSeeder::class);

        $this->seeNumRecords(5, 'tax_classes', []);
        $this->seeInDatabase('tax_classes', ['code' => 'standard', 'rate' => '20.00', 'valid_from' => '2020-01-01', 'valid_to' => '2024-12-31']);
        $this->seeInDatabase('tax_classes', ['code' => 'standard', 'rate' => '23.00', 'valid_from' => '2025-01-01', 'valid_to' => '2026-12-31']);
        $this->seeInDatabase('tax_classes', ['code' => 'standard', 'rate' => '25.00', 'valid_from' => '2027-01-01', 'valid_to' => null]);
        // Other classes are left open.
        $this->seeInDatabase('tax_classes', ['code' => 'reduced', 'rate' => '19.00', 'valid_to' => null]);
        $this->assertSame('23.00', $this->tax->inForce('standard', '2026-12-31')->rate);
        $this->assertSame('25.00', $this->tax->inForce('standard', '2027-01-01')->rate);
    }

    public function testRateInForceToday(): void
    {
        Time::setTestNow('2026-03-15 12:00:00');

        $this->assertSame('23.00', $this->tax->rateFor($this->classId('standard')));
        $this->assertSame('5.00', $this->tax->rateFor($this->classId('super_reduced')));
    }

    public function testScheduledRateChangeAppliesFromItsDay(): void
    {
        $standardId = $this->classId('standard');

        $this->db->table('tax_classes')->where('id', $standardId)->update(['valid_to' => '2027-06-30']);
        $this->db->table('tax_classes')->insert([
            'code'       => 'standard',
            'name'       => 'Tax.classes.standard',
            'rate'       => '25.00',
            'valid_from' => '2027-07-01',
        ]);

        // Products keep pointing at the old row; the rate follows the date.
        $this->assertSame('23.00', $this->tax->rateFor($standardId, '2027-06-30'));
        $this->assertSame('25.00', $this->tax->rateFor($standardId, '2027-07-01'));
        $this->assertSame('25.00', $this->tax->rateFor($standardId, Time::parse('2027-07-01 00:30:00')));
    }

    public function testNoRateBeforeTheFirstValidFrom(): void
    {
        $this->expectException(TaxException::class);

        $this->tax->rateFor($this->classId('standard'), '2024-12-31');
    }

    public function testUnknownClass(): void
    {
        $this->expectException(TaxException::class);

        $this->tax->rateFor(999_999);
    }

    public function testVatFromGrossUsesTheRateInForce(): void
    {
        $this->assertSame(230, $this->tax->vatFromGross(1230, $this->classId('standard'), '2026-01-01'));
        $this->assertSame(1900, $this->tax->vatFromGross(11900, $this->classId('reduced'), '2026-01-01'));
        $this->assertSame(38, $this->tax->vatFromGross(799, $this->classId('super_reduced'), '2026-01-01'));
    }

    public function testModelRejectsInvalidRate(): void
    {
        $model = new TaxClassModel();

        $saved = $model->insert([
            'code'       => 'bad',
            'name'       => 'Tax.classes.standard',
            'rate'       => '23.001',
            'valid_from' => '2026-01-01',
        ]);

        $this->assertFalse($saved);
        $this->assertArrayHasKey('rate', $model->errors());
    }

    public function testEntityLabelIsTranslated(): void
    {
        $taxClass = $this->tax->inForce('standard', '2026-01-01');

        $this->assertSame(lang('Tax.classes.standard'), $taxClass->getLabel());
        $this->assertNotSame('Tax.classes.standard', $taxClass->getLabel());
    }

    private function classId(string $code): int
    {
        return (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => $code]);
    }
}
