<?php

declare(strict_types=1);

use IgniterShop\Core\Config\Currency;
use IgniterShop\Core\Libraries\ShopCurrency;

if (! function_exists('currency_code')) {
    /**
     * The shop's ISO 4217 currency code (IgniterShop\Core\Config\Currency).
     */
    function currency_code(): string
    {
        return ShopCurrency::code();
    }
}

if (! function_exists('currency_symbol')) {
    /**
     * The symbol of a currency in a locale: the configured one for the
     * shop's currency, else CLDR's (€, Kč, zł, £), else the code.
     *
     * @param string|null $currency defaults to the shop's currency
     * @param string|null $locale   defaults to the current request locale
     */
    function currency_symbol(?string $currency = null, ?string $locale = null): string
    {
        $currency ??= currency_code();
        $locale ??= service('request')->getLocale();
        $override = trim(config(Currency::class)->symbol);

        if ($override !== '' && $currency === currency_code()) {
            return $override;
        }

        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE, $currency);
        $symbol = $formatter->getSymbol(NumberFormatter::CURRENCY_SYMBOL);

        return $symbol !== '' ? $symbol : $currency;
    }
}

if (! function_exists('format_money')) {
    /**
     * Formats minor units (cents) for display in the locale's way:
     * 1290 => "12,90 €" (sk), "€12.90" (en), "12,90 Kč" (cs, CZK).
     *
     * Integer arithmetic only, money is never a float: the locale data
     * gives the separators and where the symbol goes, the digits are put
     * together from the integer. Thousands and the symbol are joined with
     * a no-break space where the locale uses a space, so a price never
     * wraps across two lines.
     *
     * @param string|null $locale   defaults to the current request locale
     * @param string|null $currency defaults to the shop's currency (an order's own code for stored orders)
     */
    function format_money(int $cents, ?string $locale = null, ?string $currency = null): string
    {
        $locale ??= service('request')->getLocale();
        $currency ??= currency_code();

        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $decimal   = $formatter->getSymbol(NumberFormatter::MONETARY_SEPARATOR_SYMBOL) ?: '.';
        $grouping  = str_replace(' ', "\u{00A0}", $formatter->getSymbol(NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL));
        // The positive pattern only, e.g. "#,##0.00 ¤" or "¤#,##0.00"
        $pattern = explode(';', $formatter->getPattern())[0];

        $absolute = abs($cents);
        $units    = (string) intdiv($absolute, 100);
        $grouped  = $grouping === '' ? $units : strrev(implode(strrev($grouping), str_split(strrev($units), 3)));
        $number   = $grouped . $decimal . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        $text = preg_replace('/[#0,.]+/', $number, $pattern, 1) ?? $number;
        $text = str_replace('¤', currency_symbol($currency, $locale), $text);
        $text = str_replace(' ', "\u{00A0}", trim($text));

        return ($cents < 0 ? '-' : '') . $text;
    }
}

if (! function_exists('money_plain')) {
    /**
     * An amount in minor units as a plain number with a dot and two
     * decimals, no currency or grouping ("2750" => "27.50"), the form to
     * paste into a banking app or a field. A negative amount gets a minus.
     */
    function money_plain(int $cents): string
    {
        $absolute = abs($cents);

        return ($cents < 0 ? '-' : '') . intdiv($absolute, 100) . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
