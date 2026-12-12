<?php

declare(strict_types=1);

namespace Tests\Support\Payments;

use IgniterShop\Testing\Payments\BankAccount;

/**
 * The platform's own tests of the bank account: the test app has one in
 * `payments.bankIban` (src/Testing/app/Config/Registrar.php), so a test of a
 * shop without an account takes it away. The kit's `BankAccount` does the
 * work; `DatabaseTestCase::tearDown()` puts the config back.
 */
trait BankAccountFixtures
{
    /**
     * No IBAN in the settings and none in the config.
     */
    protected function withoutBankAccount(): void
    {
        BankAccount::without();
    }

    protected function useBankIban(string $iban): void
    {
        BankAccount::configure($iban);
    }

    protected function forgetBankAccount(): void
    {
        BankAccount::restore();
    }
}
