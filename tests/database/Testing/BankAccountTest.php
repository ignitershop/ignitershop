<?php

declare(strict_types=1);

namespace Tests\Database\Testing;

use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Payments\Config\Payments;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Payments\BankAccount;
use IgniterShop\Testing\SampleIban;

/**
 * The kit gives a test the bank account a real installation does not have in
 * its config: the platform's test app sets `payments.bankIban`, a shop's does not.
 *
 * @internal
 */
final class BankAccountTest extends DatabaseTestCase
{
    use CartFixtures;
    use OrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
    }

    protected function tearDown(): void
    {
        BankAccount::restore();

        parent::tearDown();
    }

    public function testOrderFixturesPlaceABankTransferOrderInAShopWithoutAnIban(): void
    {
        // What a shop's suite runs on: nothing from a Registrar, nothing in the settings.
        $this->shopNeverSetAnIban();
        $this->assertNull((new PaymentService())->find('bank_transfer'));

        $order = $this->placeOrder([$this->makeVariant('SKU-1', 1000) => 1]);

        $this->assertSame('bank_transfer', $order->payment_method_code);
        $this->assertSame(SampleIban::fixed(), setting('Seller.iban'));
        $this->assertNotNull((new PaymentService())->find('bank_transfer'));
    }

    public function testAnExplicitWithoutIsRespectedByTheFixtures(): void
    {
        BankAccount::without();
        $variant = $this->makeVariant('SKU-2', 1000);

        $this->expectException(OrderException::class);

        try {
            $this->placeOrder([$variant => 1]);
        } finally {
            $this->assertNull((new PaymentService())->find('bank_transfer'));
            $this->assertSame('', (string) setting('Seller.iban'));
        }
    }

    public function testRestoreForgetsWithoutSoTheFixturesAddAnIbanAgain(): void
    {
        BankAccount::without();
        BankAccount::restore();
        $this->shopNeverSetAnIban();

        BankAccount::ensure();

        $this->assertSame(SampleIban::fixed(), setting('Seller.iban'));
    }

    public function testTheSampleIbanIsTheSameEveryTime(): void
    {
        $this->assertSame(SampleIban::fixed(), SampleIban::fixed());
        $this->assertSame(SampleIban::fixed('SK'), SampleIban::fixed('SK'));
        $this->assertSame(SampleIban::fixed(), BankAccount::with());
    }

    public function testEnsureKeepsAnIbanTheShopAlreadyHas(): void
    {
        $iban = SampleIban::generate();
        BankAccount::with($iban);

        BankAccount::ensure();

        $this->assertSame($iban, setting('Seller.iban'));
    }

    public function testEnsureKeepsAnIbanFromTheConfig(): void
    {
        setting('Seller.iban', '');
        BankAccount::configure(SampleIban::generate());

        BankAccount::ensure();

        $this->assertSame('', (string) setting('Seller.iban'));
    }

    public function testWithoutHidesBankTransferAndRestoreBringsTheConfigBack(): void
    {
        $original = config(Payments::class)->bankIban;

        BankAccount::without();
        $this->assertSame('', config(Payments::class)->bankIban);
        $this->assertNull((new PaymentService())->find('bank_transfer'));

        BankAccount::restore();
        $this->assertSame($original, config(Payments::class)->bankIban);
    }

    /**
     * No IBAN anywhere, without saying so to the fixtures.
     */
    private function shopNeverSetAnIban(): void
    {
        BankAccount::configure('');
        setting('Seller.iban', '');
    }
}
