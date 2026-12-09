<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * The shop's currency. Prices, carts, orders and invoices are in it; an
 * order stores the code it was placed in.
 *
 * Amounts are integer minor units (cents) with two decimals, so currencies
 * with two minor digits work (EUR, CZK, PLN, HUF in practice, GBP, USD, …).
 * Set it once before the first order (`.env`: `currency.code = CZK`); a
 * change later does not convert stored prices.
 */
class Currency extends BaseConfig
{
    /**
     * ISO 4217 code, e.g. EUR, CZK, PLN, GBP.
     */
    public string $code = 'EUR';

    /**
     * Symbol shown with amounts; empty: the one CLDR has for the code in
     * the page's locale (€, Kč, zł, £). E.g. `currency.symbol = 'Kč'` where
     * the locale data only knows "CZK".
     */
    public string $symbol = '';
}
