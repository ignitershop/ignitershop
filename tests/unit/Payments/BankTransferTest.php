<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use Closure;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Payments\Config\Payments;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Data\PaymentInstruction;
use IgniterShop\Payments\Drivers\BankTransfer;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Libraries\OrderNumberReference;
use IgniterShop\Payments\Libraries\PaymentReference;
use IgniterShop\Testing\SampleIban;
use InvalidArgumentException;
use ReflectionClass;
use Tests\Support\Payments\DigitsPaymentReference;

/**
 * @internal
 */
final class BankTransferTest extends CIUnitTestCase
{
    public function testReturnsOfflineInstructionsWithBankDetails(): void
    {
        $config                  = new Payments();
        $config->bankIban        = SampleIban::generate();
        $config->bankBic         = 'TESTDEFF';
        $config->bankBeneficiary = 'Test Ltd';

        $instruction = (new BankTransfer($config, $this->settings([])))->start($this->method(), $this->context('2026000123', 5490));

        $this->assertSame(PaymentInstruction::TYPE_OFFLINE, $instruction->type);
        $this->assertFalse($instruction->isRedirect());
        $this->assertNull($instruction->redirectUrl);
        $this->assertSame('Payments.bankTransfer.instructions', $instruction->messageKey);
        $this->assertSame($config->bankIban, $instruction->details['iban']);
        $this->assertSame('TESTDEFF', $instruction->details['bic']);
        $this->assertSame('Test Ltd', $instruction->details['beneficiary']);
        $this->assertSame('2026000123', $instruction->details['reference']);
        $this->assertSame(5490, $instruction->details['amount_gross']);
    }

    public function testSellerSettingsTakePrecedenceOverTheConfig(): void
    {
        $config                  = new Payments();
        $config->bankIban        = SampleIban::generate();
        $config->bankBic         = 'TESTDEFF';
        $config->bankBeneficiary = 'Config Ltd';

        $iban   = SampleIban::generate();
        $driver = new BankTransfer($config, $this->settings([
            'Seller.iban'            => $iban,
            'Seller.bic'             => 'DEMODEFF',
            'Seller.bankBeneficiary' => 'Demo Ltd',
        ]));
        $details = $driver->start($this->method(), $this->context('2026000123', 100))->details;

        $this->assertSame($iban, $details['iban']);
        $this->assertSame('DEMODEFF', $details['bic']);
        $this->assertSame('Demo Ltd', $details['beneficiary']);
    }

    public function testSettingsAccountNeverTakesTheBicOfTheConfigAccount(): void
    {
        $config          = new Payments();
        $config->bankBic = 'TESTDEFF';

        $driver = new BankTransfer($config, $this->settings([
            'Seller.iban'        => SampleIban::generate(),
            'Seller.bic'         => '',
            'Seller.companyName' => 'Demo Shop Ltd',
        ]));
        $details = $driver->start($this->method(), $this->context('2026000123', 100))->details;

        $this->assertArrayNotHasKey('bic', $details);
        // Without an account holder the company name is used.
        $this->assertSame('Demo Shop Ltd', $details['beneficiary']);
    }

    public function testEmptySettingsFallBackToTheConfig(): void
    {
        $config                  = new Payments();
        $config->bankIban        = SampleIban::generate();
        $config->bankBeneficiary = 'Config Ltd';

        $driver  = new BankTransfer($config, $this->settings(['Seller.iban' => '  ', 'Seller.bankBeneficiary' => 'Ignored']));
        $details = $driver->start($this->method(), $this->context('2026000123', 100))->details;

        $this->assertSame($config->bankIban, $details['iban']);
        $this->assertSame('Config Ltd', $details['beneficiary']);
    }

    public function testTheDefaultConfigHasNoIban(): void
    {
        // The test environment sets payments.bankIban; the declared default is what a shop gets
        $this->assertSame('', (new ReflectionClass(Payments::class))->getDefaultProperties()['bankIban']);
    }

    public function testIsConfiguredOnlyWithAnIbanInTheSettingsOrTheConfig(): void
    {
        $empty           = new Payments();
        $empty->bankIban = '';
        $env             = new Payments();
        $env->bankIban   = SampleIban::generate();

        $this->assertFalse((new BankTransfer($empty, $this->settings([])))->isConfigured());
        $this->assertFalse((new BankTransfer($empty, $this->settings(['Seller.iban' => '  ', 'Seller.bic' => 'DEMODEFF'])))->isConfigured());
        $this->assertTrue((new BankTransfer($empty, $this->settings(['Seller.iban' => SampleIban::generate()])))->isConfigured());
        $this->assertTrue((new BankTransfer($env, $this->settings([])))->isConfigured());
    }

    public function testThePaymentReferenceIsTheOrderNumberByDefault(): void
    {
        $config            = new Payments();
        $config->reference = OrderNumberReference::class;

        $this->assertSame('ORD-2026-000123', PaymentReference::for(' ORD-2026-000123 ', $config));

        $instruction = (new BankTransfer($config, $this->settings([])))->start($this->method(), $this->context('ORD-2026-000123', 5490));

        $this->assertSame('ORD-2026-000123', $instruction->details['reference']);
    }

    public function testAnotherStrategyDerivesThePaymentReference(): void
    {
        $config            = new Payments();
        $config->reference = DigitsPaymentReference::class;

        $instruction = (new BankTransfer($config, $this->settings([])))->start($this->method(), $this->context('ORD-2026-000123', 5490));

        $this->assertSame('2026000123', $instruction->details['reference']);
        $this->assertSame('ORD-2026-000123', $instruction->details['order_number']);
    }

    public function testAClassThatIsNotAStrategyIsRefused(): void
    {
        $config            = new Payments();
        $config->reference = self::class; // @phpstan-ignore assign.propertyType

        $this->expectException(InvalidArgumentException::class);

        PaymentReference::for('2026000123', $config);
    }

    public function testIsOfflineWithoutRefundsOrFee(): void
    {
        $driver = new BankTransfer(new Payments());

        $this->assertFalse($driver->isOnline());
        $this->assertFalse($driver->supportsRefund());
        $this->assertTrue($driver->requiresPrepayment());
        $this->assertSame(0, $driver->feeGross($this->method()));
    }

    /**
     * A settings reader with fixed values; any other key is unset.
     *
     * @param array<string, string> $values
     *
     * @return Closure(string): ?string
     */
    private function settings(array $values): Closure
    {
        return static fn (string $key): ?string => $values[$key] ?? null;
    }

    private function method(): PaymentMethod
    {
        return new PaymentMethod(['code' => 'bank_transfer', 'driver' => BankTransfer::class, 'fee_gross' => 0]);
    }

    private function context(string $number, int $amount): PaymentContext
    {
        return new PaymentContext('01JD0000000000000000000000', $number, $amount, 'customer@example.com');
    }
}
