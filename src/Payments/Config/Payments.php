<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Payments\Contracts\PaymentQrProviderInterface;
use IgniterShop\Payments\Contracts\PaymentReferenceInterface;
use IgniterShop\Payments\Drivers\BankTransfer;
use IgniterShop\Payments\Drivers\CashOnDelivery;
use IgniterShop\Payments\Libraries\OrderNumberReference;

/**
 * Payment settings. Override the bank details per environment in .env:
 *
 *     payments.bankIban        = ...
 *     payments.bankBic         = ...
 *     payments.bankBeneficiary = ...
 */
class Payments extends BaseConfig
{
    /**
     * The account of a bank transfer when the shop settings (Seller.iban)
     * have none. Set it in .env, never in code. Empty: bank transfer is
     * not offered until an IBAN is set here or in the settings.
     */
    public string $bankIban = '';

    public string $bankBic         = '';
    public string $bankBeneficiary = '';

    /**
     * Days the customer has to pay a bank transfer.
     */
    public int $bankTransferDueDays = 7;

    /**
     * How the payment reference of an order is derived: what the customer
     * quotes with a bank transfer and what a gateway gets as its reference.
     * The default is the order number as it is; a country pack replaces it
     * where banks expect another form.
     *
     * @var class-string<PaymentReferenceInterface>
     */
    public string $reference = OrderNumberReference::class;

    /**
     * Payment drivers by code => class of a PaymentDriverInterface. The
     * code is what `payment_methods.driver` stores, so a class can move
     * without touching the data. Only drivers listed here can be chosen in
     * the admin or used at checkout, and each class is checked before it
     * is built. A domain or an installation adds its own
     * from a Config/Registrar.php (string keys are merged):
     *
     *     public static function Payments(): array
     *     {
     *         return ['drivers' => [MyGateway::CODE => MyGateway::class]];
     *     }
     *
     * @var array<string, string>
     */
    public array $drivers = [
        BankTransfer::CODE   => BankTransfer::class,
        CashOnDelivery::CODE => CashOnDelivery::class,
    ];

    /**
     * Payment QR standards for bank transfers, in order of preference: the
     * first provider that supports a payment draws its code on the order
     * page, in the confirmation e-mail and on the invoice. Empty by
     * default: no QR code anywhere. A country pack appends its standard
     * through its Registrar.
     *
     * @var list<class-string<PaymentQrProviderInterface>>
     */
    public array $qrProviders = [];
}
