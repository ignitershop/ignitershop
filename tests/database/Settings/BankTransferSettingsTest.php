<?php

declare(strict_types=1);

namespace Tests\Database\Settings;

use CodeIgniter\Config\Services;
use IgniterShop\Payments\Config\Payments;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Database\Seeds\PaymentMethodSeeder;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\SampleIban;

/**
 * The bank transfer driver reads the account from the shop settings and
 * falls back to the Payments config without one.
 *
 * @internal
 */
final class BankTransferSettingsTest extends DatabaseTestCase
{
    protected $seed = PaymentMethodSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testUsesTheAccountFromTheSellerSettings(): void
    {
        $iban = SampleIban::generate();

        (new SellerSettings())->save([
            'companyName' => 'Demo Shop Ltd',
            'iban'        => $iban,
            'bic'         => 'DEMODEFF',
        ]);

        $details = $this->start();

        $this->assertSame($iban, $details['iban']);
        $this->assertSame('DEMODEFF', $details['bic']);
        $this->assertSame('Demo Shop Ltd', $details['beneficiary']);
    }

    public function testFallsBackToThePaymentsConfig(): void
    {
        $details = $this->start();

        $this->assertSame(config(Payments::class)->bankIban, $details['iban']);
        $this->assertSame(config(Payments::class)->bankBeneficiary, $details['beneficiary']);
    }

    /**
     * @return array<string, int|string>
     */
    private function start(): array
    {
        return (new PaymentService())
            ->start('bank_transfer', new PaymentContext('01JD0000000000000000000000', '2026000042', 7350, 'customer@example.com'))
            ->details;
    }
}
