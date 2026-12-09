<?php

declare(strict_types=1);

namespace IgniterShop\Settings\Validation;

/**
 * Validation rules for bank details.
 *
 * @internal
 */
final class SettingsRules
{
    /**
     * IBAN lengths that are checked exactly, by country code. Other
     * countries get the generic 15 to 34 characters.
     */
    public const array IBAN_LENGTHS = [
        'AT' => 20,
        'CZ' => 24,
        'DE' => 22,
        'HU' => 28,
        'PL' => 28,
        'SK' => 24,
    ];

    /**
     * IBAN with a valid check sum (ISO 13616, mod 97). Spaces and lower
     * case are accepted; store formatIban() of it.
     */
    public function valid_iban(?string $str = null, ?string &$error = null): bool
    {
        if ($str !== null && self::isValidIban($str)) {
            return true;
        }

        $error = $this->message('iban');

        return false;
    }

    /**
     * BIC (SWIFT code): 8 or 11 characters.
     */
    public function valid_bic(?string $str = null, ?string &$error = null): bool
    {
        if ($str !== null && preg_match('/\A[A-Z]{4}[A-Z]{2}[A-Z0-9]{2}(?:[A-Z0-9]{3})?\z/', strtoupper(trim($str))) === 1) {
            return true;
        }

        $error = $this->message('bic');

        return false;
    }

    public static function isValidIban(string $iban): bool
    {
        $iban = self::compact($iban);

        if (preg_match('/\A[A-Z]{2}\d{2}[A-Z0-9]{11,30}\z/', $iban) !== 1) {
            return false;
        }

        $country = substr($iban, 0, 2);

        if (isset(self::IBAN_LENGTHS[$country]) && strlen($iban) !== self::IBAN_LENGTHS[$country]) {
            return false;
        }

        // Move the country and check digits to the end, turn letters into
        // numbers (A = 10 … Z = 35) and take the remainder piece by piece,
        // so no big-number arithmetic is needed.
        $rearranged = substr($iban, 4) . substr($iban, 0, 4);
        $digits     = '';

        foreach (str_split($rearranged) as $character) {
            $digits .= ctype_digit($character) ? $character : (string) (ord($character) - 55);
        }

        $remainder = 0;

        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder . $chunk) % 97;
        }

        return $remainder === 1;
    }

    /**
     * Upper case without spaces: "de89 3704 …" => "DE89370400…".
     */
    public static function compact(string $iban): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $iban));
    }

    /**
     * In groups of four, the way an IBAN is printed.
     */
    public static function formatIban(string $iban): string
    {
        return trim(chunk_split(self::compact($iban), 4, ' '));
    }

    private function message(string $key): string
    {
        $line = lang('Settings.validation.' . $key);

        return is_string($line) ? $line : 'Settings.validation.' . $key;
    }
}
