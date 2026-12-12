<?php

declare(strict_types=1);

namespace IgniterShop\Testing;

use IgniterShop\Settings\Validation\SettingsRules;
use InvalidArgumentException;

/**
 * Random IBANs with correct check digits for tests and demo data, so no
 * real or country-bound account number is written into the code:
 *
 *     $iban = SampleIban::generate();          // "DE47 5021 0900 1234 5678 90"
 *     $iban = SampleIban::generate('AT', false);
 *     $bad  = SampleIban::invalid($iban);      // same shape, wrong check sum
 *
 * The account part is numeric and as long as the country's IBAN requires
 * (the countries whose length the platform checks, see
 * `SettingsRules::IBAN_LENGTHS`). A test derives what it expects from the
 * generated value instead of a literal.
 */
final class SampleIban
{
    /**
     * A valid IBAN (ISO 13616, mod 97) of the country, in groups of four
     * or compact.
     */
    public static function generate(string $country = 'DE', bool $grouped = true): string
    {
        $country = strtoupper($country);
        $length  = SettingsRules::IBAN_LENGTHS[$country] ?? null;

        if ($length === null) {
            throw new InvalidArgumentException('No IBAN length is known for "' . $country . '", use one of ' . implode(', ', array_keys(SettingsRules::IBAN_LENGTHS)) . '.');
        }

        $bban = '';

        for ($i = 0; $i < $length - 4; $i++) {
            $bban .= (string) random_int(0, 9);
        }

        return self::build($country, $bban, $grouped);
    }

    /**
     * The same valid IBAN every time (the account part counts 1, 2, 3 …), for
     * a test that compares rendered output and must not change from run to run.
     */
    public static function fixed(string $country = 'DE', bool $grouped = true): string
    {
        $country = strtoupper($country);
        $length  = SettingsRules::IBAN_LENGTHS[$country] ?? null;

        if ($length === null) {
            throw new InvalidArgumentException('No IBAN length is known for "' . $country . '", use one of ' . implode(', ', array_keys(SettingsRules::IBAN_LENGTHS)) . '.');
        }

        $bban = '';

        for ($i = 0; strlen($bban) < $length - 4; $i++) {
            $bban .= (string) (($i + 1) % 10);
        }

        return self::build($country, $bban, $grouped);
    }

    private static function build(string $country, string $bban, bool $grouped): string
    {
        $iban = $country . self::checkDigits($country, $bban) . $bban;

        return $grouped ? SettingsRules::formatIban($iban) : $iban;
    }

    /**
     * The same IBAN with its last digit changed, which always breaks the
     * mod 97 check sum. Grouping is kept.
     */
    public static function invalid(string $iban): string
    {
        $last = substr($iban, -1);

        if (! ctype_digit($last)) {
            throw new InvalidArgumentException('The IBAN must end in a digit.');
        }

        return substr($iban, 0, -1) . (((int) $last + 1) % 10);
    }

    private static function checkDigits(string $country, string $bban): string
    {
        // The account part, then the country as numbers (A = 10 … Z = 35)
        // and "00"; the check digits are 98 minus the remainder by 97.
        $digits = $bban;

        foreach (str_split($country) as $letter) {
            $digits .= (string) (ord($letter) - 55);
        }

        $remainder = 0;

        foreach (str_split($digits . '00', 7) as $chunk) {
            $remainder = (int) ($remainder . $chunk) % 97;
        }

        return str_pad((string) (98 - $remainder), 2, '0', STR_PAD_LEFT);
    }
}
