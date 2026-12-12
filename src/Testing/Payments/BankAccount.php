<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Payments;

use CodeIgniter\Config\Services;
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
 * bank transfer: a fixed sample IBAN goes into the settings when the shop has
 * none, unless the test called `without()`. The IBAN is a setting, which the
 * test's transaction rolls back; the config, and the memory of `without()`, are
 * put back by `DatabaseTestCase::tearDown()` (or `restore()` in `tearDown()`,
 * in a test that is not one).
 */
final class BankAccount
{
    private static ?string $originalConfigIban = null;
    private static ?Payments $changedConfig    = null;

    /**
     * Set by `without()`: the test wants no account, `ensure()` leaves it so.
     */
    private static bool $declined = false;

    /**
     * Puts an IBAN in the settings (`Seller.iban`), a fixed sample one when none is given.
     */
    public static function with(?string $iban = null): string
    {
        $iban ??= SampleIban::fixed();
        self::$declined = false;
        setting('Seller.iban', $iban);

        return $iban;
    }

    /**
     * No IBAN in the settings and none in the config, and `ensure()` (so
     * `OrderFixtures`) does not add one until `with()` or `restore()`.
     */
    public static function without(): void
    {
        self::configure('');
        self::$declined = true;
        setting('Seller.iban', '');
    }

    /**
     * Sets `payments.bankIban` in the config, the way a shop does in `.env`.
     */
    public static function configure(string $iban): void
    {
        $config = config(Payments::class);

        if (self::$changedConfig !== $config) {
            self::$originalConfigIban = $config->bankIban;
            self::$changedConfig      = $config;
        }

        $config->bankIban = $iban;
    }

    /**
     * Adds the fixed sample IBAN to the settings unless the shop has one
     * already or the test called `without()`.
     */
    public static function ensure(): void
    {
        if (self::$declined) {
            return;
        }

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
     * Puts back the config value `configure()` and `without()` changed,
     * forgets `without()` and resets the settings service.
     */
    public static function restore(): void
    {
        if (self::$originalConfigIban !== null && self::$changedConfig !== null && self::$changedConfig === config(Payments::class)) {
            self::$changedConfig->bankIban = self::$originalConfigIban;
        }

        self::$originalConfigIban = null;
        self::$changedConfig      = null;
        self::$declined           = false;

        Services::resetSingle('settings');
    }
}
