<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

/**
 * The number for a `tel:` link from a phone as people write it: digits and a
 * leading plus only, without the optional trunk zero in "+421 (0) 900 123 456".
 */
final class PhoneLink
{
    /**
     * @return string the dialable number, empty when there are no digits
     */
    public static function number(string $phone): string
    {
        $phone = (string) preg_replace('/\(\s*0\s*\)/', '', $phone);

        return (string) preg_replace('/[^0-9+]/', '', $phone);
    }

    /**
     * @return string|null the `tel:` href, null without a number
     */
    public static function href(string $phone): ?string
    {
        $number = self::number($phone);

        return $number === '' ? null : 'tel:' . $number;
    }
}
