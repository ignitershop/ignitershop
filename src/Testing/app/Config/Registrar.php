<?php

declare(strict_types=1);

namespace Config;

/**
 * The installation settings the package's tests run with: a shop whose
 * default language is English, the generic case, with Slovak as the second
 * language (the list is appended to the framework's default `en`), so
 * translations and language switching are tested too.
 *
 * A package whose tests need another default language (a country pack)
 * defines the constant `IGNITERSHOP_TEST_LOCALE` in its phpunit.xml.dist:
 *
 *     <php><const name="IGNITERSHOP_TEST_LOCALE" value="sk"/></php>
 */
class Registrar
{
    public static function App(): array
    {
        $default = defined('IGNITERSHOP_TEST_LOCALE') ? (string) constant('IGNITERSHOP_TEST_LOCALE') : 'en';

        return [
            'defaultLocale'    => $default,
            'supportedLocales' => array_values(array_unique(array_diff(['sk', $default], ['en']))),
            'appTimezone'      => 'Europe/Bratislava',
        ];
    }

    /**
     * Switches a cell off the way an installation does (tests of
     * Slots::$disabled); no test registers this one.
     *
     * @return array{disabled: list<string>}
     */
    public static function Slots(): array
    {
        return [
            'disabled' => ['Tests\\Support\\Core\\FakeSlotCells::registrarDisabled'],
        ];
    }

    /**
     * The demo shop sells from Slovakia, so the fixtures (addresses,
     * shipping methods seeded for the seller's country) have a home
     * country. The platform itself has none: tests of that pin it.
     *
     * @return array<string, string>
     */
    public static function Seller(): array
    {
        return [
            'countryCode' => 'SK',
        ];
    }

    /**
     * The demo shop has a bank account, so the fixtures can place orders
     * with bank transfer, which is not offered without an IBAN.
     *
     * @return array<string, string>
     */
    public static function Payments(): array
    {
        return [
            'bankIban' => 'DE89 3704 0044 0532 0130 00',
        ];
    }
}
