<?php

declare(strict_types=1);

namespace Tests\Database\Payments;

use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Data\PaymentInstruction;
use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Database\Seeds\PaymentMethodSeeder;
use IgniterShop\Payments\Drivers\BankTransfer;
use IgniterShop\Payments\Exceptions\InvalidDriverException;
use IgniterShop\Payments\Exceptions\UnknownPaymentMethodException;
use IgniterShop\Payments\Models\PaymentMethodModel;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Shipping\Drivers\Pickup;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\SampleIban;
use Tests\Support\Payments\BankAccountFixtures;

/**
 * @internal
 */
final class PaymentServiceTest extends DatabaseTestCase
{
    use BankAccountFixtures;

    protected $seed = PaymentMethodSeeder::class;

    protected function tearDown(): void
    {
        $this->forgetBankAccount();

        parent::tearDown();
    }

    public function testBankTransferIsOfferedWithAnAccount(): void
    {
        $this->useBankIban(SampleIban::generate());
        $service = new PaymentService();

        $this->assertSame(['bank_transfer', 'cash_on_delivery'], array_map(static fn (PaymentOption $o): string => $o->code, $service->available()));
        $this->assertInstanceOf(PaymentOption::class, $service->find('bank_transfer'));
        $this->assertSame(PaymentInstruction::TYPE_OFFLINE, $service->start('bank_transfer', $this->context())->type);
    }

    public function testBankTransferIsOfferedWithTheIbanOfTheSettings(): void
    {
        $this->withoutBankAccount();
        setting('Seller.iban', SampleIban::generate());

        $this->assertInstanceOf(PaymentOption::class, (new PaymentService())->find('bank_transfer'));
    }

    public function testBankTransferIsHiddenAndRefusedWithoutAnAccount(): void
    {
        $this->withoutBankAccount();
        $service = new PaymentService();

        $this->assertSame(['cash_on_delivery'], array_map(static fn (PaymentOption $o): string => $o->code, $service->available()));
        $this->assertNull($service->find('bank_transfer'));

        $this->expectException(UnknownPaymentMethodException::class);
        $service->start('bank_transfer', $this->context());
    }

    public function testSeederCreatesBankTransferAndCashOnDelivery(): void
    {
        $this->seeInDatabase('payment_methods', ['code' => 'bank_transfer', 'driver' => BankTransfer::CODE, 'fee_gross' => 0]);
        $this->seeInDatabase('payment_methods', ['code' => 'cash_on_delivery', 'fee_gross' => 150]);
        $this->seeInDatabase('payment_method_translations', ['locale' => Locales::default(), 'name' => lang('Payments.seed.cashOnDelivery.name')]);
        $this->seeInDatabase('payment_method_translations', ['locale' => Locales::second(), 'name' => lang('Payments.seed.bankTransfer.name', [], Locales::second())]);
    }

    public function testSeederIsIdempotent(): void
    {
        $this->seed(PaymentMethodSeeder::class);

        $this->seeNumRecords(2, 'payment_methods', []);
        $this->seeNumRecords(4, 'payment_method_translations', []);
    }

    public function testListsActiveMethodsWithFees(): void
    {
        $options = (new PaymentService())->available();

        $this->assertSame(['bank_transfer', 'cash_on_delivery'], array_map(static fn (PaymentOption $o): string => $o->code, $options));
        $this->assertSame(lang('Payments.seed.bankTransfer.name'), $options[0]->name);
        $this->assertSame(0, $options[0]->feeGross);
        $this->assertFalse($options[0]->isOnline);
        $this->assertSame(lang('Payments.seed.cashOnDelivery.name'), $options[1]->name);
        $this->assertSame(150, $options[1]->feeGross);
    }

    public function testSeederAllowsCashOnDeliveryWithTheCourierOnly(): void
    {
        $this->seeInDatabase('payment_methods', ['code' => 'bank_transfer', 'allowed_shipping_codes' => null]);
        $this->assertSame(['courier'], json_decode((string) $this->grabFromDatabase('payment_methods', 'allowed_shipping_codes', ['code' => 'cash_on_delivery']), true));
    }

    public function testListsOnlyMethodsAllowedWithTheShipping(): void
    {
        $service = new PaymentService();
        $codes   = static fn (array $options): array => array_map(static fn (PaymentOption $o): string => $o->code, $options);

        $this->assertSame(['bank_transfer', 'cash_on_delivery'], $codes($service->available()));
        $this->assertSame(['bank_transfer', 'cash_on_delivery'], $codes($service->available('courier')));
        $this->assertSame(['bank_transfer'], $codes($service->available('pickup')));
    }

    public function testFindRefusesACombinationThatIsNotAllowed(): void
    {
        $service = new PaymentService();

        $option = $service->find('cash_on_delivery');
        $this->assertInstanceOf(PaymentOption::class, $option);
        $this->assertSame(['courier'], $option->allowedShippingCodes);
        $this->assertInstanceOf(PaymentOption::class, $service->find('cash_on_delivery', 'courier'));
        $this->assertNull($service->find('cash_on_delivery', 'pickup'));
    }

    public function testFindSkipsInactiveMethods(): void
    {
        model(PaymentMethodModel::class, false)->where('code', 'cash_on_delivery')->set('is_active', 0)->update();

        $service = new PaymentService();

        $this->assertNull($service->find('cash_on_delivery'));
        $this->assertInstanceOf(PaymentOption::class, $service->find('bank_transfer'));
        $this->assertCount(1, $service->available());
    }

    public function testStartsBankTransfer(): void
    {
        $instruction = (new PaymentService())->start('bank_transfer', $this->context());

        $this->assertSame(PaymentInstruction::TYPE_OFFLINE, $instruction->type);
        $this->assertSame('2026000042', $instruction->details['reference']);
        $this->assertSame(7350, $instruction->details['amount_gross']);
    }

    public function testStartRejectsUnknownMethod(): void
    {
        $this->expectException(UnknownPaymentMethodException::class);

        (new PaymentService())->start('bitcoin', $this->context());
    }

    public function testDriverFromAnotherModuleIsRejected(): void
    {
        $this->db->table('payment_methods')->insert([
            'code'      => 'rogue',
            'driver'    => Pickup::CODE,
            'fee_gross' => 0,
            'is_active' => 1,
            'position'  => 0,
        ]);

        $service = new PaymentService();

        $this->assertNull($service->find('rogue'));
        $this->assertCount(2, $service->available());

        $this->expectException(InvalidDriverException::class);
        $service->start('rogue', $this->context());
    }

    public function testModelRejectsDuplicateCode(): void
    {
        $model = model(PaymentMethodModel::class, false);

        $this->assertFalse($model->insert(['code' => 'bank_transfer', 'driver' => BankTransfer::CODE, 'fee_gross' => 0]));
        $this->assertArrayHasKey('code', $model->errors());
    }

    private function context(): PaymentContext
    {
        return new PaymentContext('01JD0000000000000000000000', '2026000042', 7350, 'customer@example.com');
    }

    public function testPrepaymentCodesListsTheMethodsThatMustBePaidFirst(): void
    {
        $db = db_connect();
        $db->table('payment_methods')->insert(['code' => 'broken', 'driver' => 'not-registered', 'fee_gross' => 0, 'is_active' => 1, 'position' => 8]);
        $db->table('payment_methods')->insert(['code' => 'old_transfer', 'driver' => 'bank_transfer', 'fee_gross' => 0, 'is_active' => 0, 'position' => 9]);

        $codes = (new PaymentService())->prepaymentCodes();
        sort($codes);

        // Bank transfers, active or not; not cash on delivery, not a broken driver
        $this->assertSame(['bank_transfer', 'old_transfer'], $codes);
    }
}
