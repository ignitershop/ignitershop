<?php

declare(strict_types=1);

namespace IgniterShop\Settings\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Seller details. These are only the defaults: the values are edited in
 * the admin (admin/settings) and stored by codeigniter4/settings, so read
 * them with setting('Seller.<property>') or SellerSettings, never from this
 * class directly.
 *
 * Empty bank details fall back to the Payments config (.env), see
 * IgniterShop\Payments\Drivers\BankTransfer.
 */
class Seller extends BaseConfig
{
    public string $companyName = '';

    /**
     * Company (register) id, in the format of the seller's country.
     */
    public string $companyId = '';

    /**
     * Tax id.
     */
    public string $taxId = '';

    /**
     * VAT id, null when the seller is not a VAT payer.
     */
    public ?string $vatId = null;

    public string $street = '';
    public string $city   = '';
    public string $zip    = '';

    /**
     * ISO 3166-1 alpha-2. The seller's country is the shop's home country
     * (SellerSettings::homeCountry()): the checkout preselects it, the
     * business ids of the seller are checked in its format and gateways
     * and carriers default to it. Empty until the seller details are
     * filled in; an installation may preset it from its Registrar.
     */
    public string $countryCode = '';

    public string $email = '';
    public string $phone = '';

    /**
     * In groups of four, e.g. "DE89 3704 0044 0532 0130 00".
     */
    public string $iban = '';

    public string $bic             = '';
    public string $bankBeneficiary = '';

    /**
     * Free text printed at the bottom of invoices, e.g. the register entry.
     */
    public string $invoiceFooter = '';

    /**
     * The trade register line printed on invoices: the register the
     * business is entered in and its number there.
     */
    public string $tradeRegisterText = '';
}
