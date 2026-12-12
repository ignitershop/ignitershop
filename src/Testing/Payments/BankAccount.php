<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Payments;

use IgniterShop\Payments\Config\Payments;
use IgniterShop\Testing\SampleIban;

/**
 * The bank account of the shop in a test. Bank transfer is not offered
 * without an IBAN, and a shop (unlike the platform's own test app) has none
 * in its config, the seller enters it in the admin:
 *
 *     BankAccount::with();                  // a sample IBAN in the settings
 *     BankAccount::with($iban);             // this one
 *     BankAccount::without();               // none, in the settings or the config
 *
 * `OrderFixtures` calls `ensure()` itself when it builds checkout data for
 * bank transfer. The IBAN goes into the settings, which the test's
 * transaction rolls back; a change of the config is put back by
 * `DatabaseTestCase::tearDown()` (or `restore()`, in a test that is not one).
 */
final class BankAccount
{
    private static ?string $originalConfigIban = null;

    /**
     * Puts an IBAN in the settings (`Seller.iban`), a sample one when none is given.
     */
    public static function with(?string $iban = null): string
    {
        $iban ??= SampleIban::generate();
        setting('Seller.iban', $iban);

        return $iban;
    }

    /**
     * No IBAN in the settings and none in the config.
     */
    public static function without(): void
    {
        self::configure('');
        setting('Seller.iban', '');
    }

    /**
     * Sets `payments.bankIban` in the config, the way a shop does in `.env`.
     */
    public static function configure(string $iban): void
    {
        $config = config(Payments::class);

        self::$originalConfigIban ??= $config->bankIban;
        $config->bankIban = $iban;
    }

    /**
     * Adds a sample IBAN to the settings unless the shop has one already.
     */
    public static function ensure(): void
    {
        $fromSettings = setting('Seller.iban');

        if (is_string($fromSettings) && trim($fromSettings) !== '') {
            return;
        }

        if (trim(config(Payments::class)->bankIban) !== '') {
            return;
        }

        self::with();
    }

    /**
     * Puts back the config value `configure()` and `without()` changed.
     */
    public static function restore(): void
    {
        if (self::$originalConfigIban !== null) {
            config(Payments::class)->bankIban = self::$originalConfigIban;
            self::$originalConfigIban         = null;
        }
    }
}
