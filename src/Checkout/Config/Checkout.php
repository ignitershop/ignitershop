<?php

declare(strict_types=1);

namespace IgniterShop\Checkout\Config;

use CodeIgniter\Config\BaseConfig;

class Checkout extends BaseConfig
{
    /**
     * Code of the terms page (Pages domain). Its current published version
     * is what the customer accepts and is stored on the order; without a
     * published terms page nobody can place an order.
     */
    public string $termsPageCode = 'terms';

    /**
     * Codes of the pages (Pages domain) linked below the terms checkbox
     * for information, in this order: they are read, not accepted. A page
     * that does not exist or is not published is left out.
     *
     * @var list<string>
     */
    public array $infoPageCodes = ['privacy', 'withdrawal', 'complaints'];

    /**
     * Order attempts (POST checkout) one IP address may make per minute.
     */
    public int $attemptsPerMinute = 10;

    /**
     * Requests one IP address may make per minute to each of the checkout
     * form's background POSTs (checkout/methods, checkout/pickup-point,
     * checkout/contact). The pickup point calls the carrier's API.
     */
    public int $updatesPerMinute = 30;

    /**
     * Country preselected on an empty form (ISO 3166-1 alpha-2). Empty:
     * the seller's country when it is among the offered ones, else the
     * only offered country, else none and the customer has to choose. See
     * CheckoutCountries.
     */
    public string $defaultCountry = '';

    /**
     * Countries offered in the address forms (ISO 3166-1 alpha-2), in this
     * order; names come from intl in the visitor's language. A country
     * already on the cart stays selectable even when not listed. Empty:
     * the seller's country only, and every country while the seller
     * details are not filled in.
     *
     * @var list<string>
     */
    public array $countries = [];

    /**
     * Card and wallet logos shown next to an online payment method, file
     * names from the Tabler payment logos (public/assets/vendor/tabler/payments).
     *
     * @var list<string>
     */
    public array $onlinePaymentLogos = ['visa', 'mastercard', 'applepay', 'google-pay'];

    /**
     * Icon of an offline payment method by its code (Tabler Icons, outline).
     *
     * @var array<string, string>
     */
    public array $paymentIcons = [
        'bank_transfer'    => 'building-bank',
        'cash_on_delivery' => 'cash',
    ];
}
