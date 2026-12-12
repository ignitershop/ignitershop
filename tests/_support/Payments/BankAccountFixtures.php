<?php

declare(strict_types=1);

namespace Tests\Support\Payments;

use CodeIgniter\Config\Services;
use IgniterShop\Payments\Config\Payments;

/**
 * Puts the bank account of the shop in or out: the test app has
 * one in `payments.bankIban` (src/Testing/app/Config/Registrar.php), so a test of a shop
 * without an account takes it away. Call forgetBankAccount() in tearDown().
 */
trait BankAccountFixtures
{
    private ?string $originalBankIban = null;

    /**
     * No IBAN in the settings and none in the config.
     */
    protected function withoutBankAccount(): void
    {
        $this->useBankIban('');
        setting('Seller.iban', '');
    }

    protected function useBankIban(string $iban): void
    {
        $config = config(Payments::class);

        $this->originalBankIban ??= $config->bankIban;
        $config->bankIban = $iban;
    }

    protected function forgetBankAccount(): void
    {
        if ($this->originalBankIban !== null) {
            config(Payments::class)->bankIban = $this->originalBankIban;
            $this->originalBankIban           = null;
        }

        Services::resetSingle('settings');
    }
}
