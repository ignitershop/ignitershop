<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use IgniterShop\Core\Libraries\ShopCurrency;
use IgniterShop\Orders\Entities\Payment;
use IgniterShop\Payments\Data\PaymentQr;
use IgniterShop\Payments\Data\PaymentQrRequest;
use IgniterShop\Payments\Libraries\PaymentQrCodes;

/**
 * Turns the offline instructions kept on a payment (bank transfer details,
 * cash on delivery amount) into text and labelled rows for the order page
 * and the e-mails, plus the payment QR code of a bank transfer.
 *
 * @internal
 */
final class PaymentInstructions
{
    /**
     * Details shown as rows, in this order; others are left out.
     */
    private const array SHOWN = ['beneficiary', 'iban', 'bic', 'reference', 'amount_gross'];

    /**
     * @param string|null $currency ISO 4217 code of the order; the shop's currency when null
     *
     * @return array{message: string, rows: list<array{label: string, value: string}>, qr: PaymentQr|null}|null null when there is nothing to show
     */
    public static function present(?Payment $payment, string $locale, ?string $currency = null): ?array
    {
        $instructions = $payment?->instructions();

        if ($instructions === null) {
            return null;
        }

        helper('money');

        $details = $instructions['details'];
        $rows    = [];

        foreach (self::SHOWN as $key) {
            if (! isset($details[$key]) || (string) $details[$key] === '') {
                continue;
            }

            $rows[] = [
                'label' => lang('Orders.payment.details.' . $key, [], $locale),
                'value' => $key === 'amount_gross' ? format_money((int) $details[$key], $locale) : (string) $details[$key],
            ];
        }

        return [
            'message' => lang($instructions['message_key'], $details, $locale),
            'rows'    => $rows,
            'qr'      => self::qr($details, $locale, $currency),
        ];
    }

    /**
     * The payment QR code for details that hold an account and an amount
     * (bank transfer), when a provider supports them; null otherwise.
     *
     * @param array<string, int|string> $details
     */
    private static function qr(array $details, string $locale, ?string $currency): ?PaymentQr
    {
        $orderNumber = (string) ($details['order_number'] ?? '');
        $note        = $orderNumber !== '' ? lang('Payments.paymentQr.note', [$orderNumber], $locale) : '';

        return (new PaymentQrCodes())->for(
            PaymentQrRequest::fromDetails($details, $currency ?? ShopCurrency::code(), $note),
            $locale,
        );
    }
}
