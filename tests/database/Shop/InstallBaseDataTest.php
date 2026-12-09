<?php

declare(strict_types=1);

namespace Tests\Database\Shop;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Core\Config\Install;
use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Tax\Services\TaxService;
use IgniterShop\Testing\DatabaseTestCase;
use Tests\Support\InMemorySettings;

/**
 * The base data of a shop with no country pack and no seeders of its own:
 * the platform's defaults, read without any Registrar.
 *
 * @internal
 */
final class InstallBaseDataTest extends DatabaseTestCase
{
    use InMemorySettings;

    protected function tearDown(): void
    {
        $this->restoreSettings();
        BaseConfig::$override = true;

        parent::tearDown();
    }

    public function testDefaultSeedersHaveNamedSlotsAndNoRegionalService(): void
    {
        $seeders = $this->platformSeeders();

        $this->assertSame(['tax', 'payments', 'shipping', 'legalPages'], array_keys($seeders));

        foreach ($seeders as $seeder) {
            $this->assertTrue(class_exists($seeder));
            $this->assertMatchesRegularExpression('/\AIgniterShop\\\\(Tax|Payments|Shipping|Pages)\\\\/', $seeder, 'Only the platform\'s own domains, no country pack or add-on.');
        }
    }

    public function testSeededShopIsUsableAndASecondRunAddsNothing(): void
    {
        $this->useInMemorySettings();
        setting()->set('Seller.countryCode', 'at');

        for ($run = 1; $run <= 2; $run++) {
            foreach ($this->platformSeeders() as $seeder) {
                $this->seed($seeder);
            }

            $this->seeNumRecords(1, 'tax_classes', []);
            $this->seeNumRecords(2, 'payment_methods', []);
            $this->seeNumRecords(2, 'shipping_methods', []);
            $this->seeNumRecords(5, 'pages', []);
        }

        // A product can be created: the standard class exists, at 0 %
        $this->assertSame('0.00', (new TaxService())->inForce('standard')->rate);

        // The courier delivers within the seller's country, and cash on
        // delivery goes with it only
        $this->assertSame(['AT'], json_decode((string) $this->grabFromDatabase('shipping_methods', 'countries', ['code' => 'courier']), true));
        $this->seeInDatabase('shipping_methods', ['code' => 'pickup', 'countries' => null]);
        $this->assertSame(['courier'], json_decode((string) $this->grabFromDatabase('payment_methods', 'allowed_shipping_codes', ['code' => 'cash_on_delivery']), true));
        $this->assertInstanceOf(PaymentOption::class, (new PaymentService())->find('bank_transfer'));
    }

    /**
     * @return array<int|string, class-string>
     */
    private function platformSeeders(): array
    {
        BaseConfig::$override = false;
        $seeders              = (new Install())->seeders;
        BaseConfig::$override = true;

        return $seeders;
    }
}
