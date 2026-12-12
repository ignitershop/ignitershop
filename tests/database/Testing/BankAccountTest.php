<?php

declare(strict_types=1);

namespace Tests\Database\Testing;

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
        // What a shop's suite runs on: no value from a Registrar, none in the settings.
        BankAccount::without();
        $this->assertNull((new PaymentService())->find('bank_transfer'));

        $order = $this->placeOrder([$this->makeVariant('SKU-1', 1000) => 1]);

        $this->assertSame('bank_transfer', $order->payment_method_code);
        $this->assertNotNull((new PaymentService())->find('bank_transfer'));
    }

    public function testEnsureKeepsAnIbanTheShopAlreadyHas(): void
    {
        $iban = SampleIban::generate();
        BankAccount::without();
        BankAccount::with($iban);

        BankAccount::ensure();

        $this->assertSame($iban, setting('Seller.iban'));
    }

    public function testEnsureKeepsAnIbanFromTheConfig(): void
    {
        BankAccount::without();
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
}
