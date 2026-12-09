<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use IgniterShop\Core\Config\Currency;

/**
 * The shop's currency for code that does not load the money helper.
 */
final class ShopCurrency
{
    /**
     * ISO 4217 code, upper case (IgniterShop\Core\Config\Currency::$code).
     */
    public static function code(): string
    {
        return strtoupper(trim(config(Currency::class)->code));
    }
}
