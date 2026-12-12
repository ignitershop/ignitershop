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
     * Details the order page offers a copy button for: what a customer
     * types into the banking app.
     */
    private const array COPYABLE = ['iban', 'reference', 'amount_gross'];

    /**
     * @param string|null $currency ISO 4217 code of the order; the shop's currency when null
     *
     * @return array{message: string, rows: list<array{key: string, label: string, value: string, copy: string|null}>, qr: PaymentQr|null}|null null when there is nothing to show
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
                'key'   => $key,
                'label' => lang('Orders.payment.details.' . $key, [], $locale),
                'value' => $key === 'amount_gross' ? format_money((int) $details[$key], $locale) : (string) $details[$key],
                'copy'  => in_array($key, self::COPYABLE, true) ? self::copyValue($key, $details[$key]) : null,
            ];
        }

        return [
            'message' => lang($instructions['message_key'], $details, $locale),
            'rows'    => $rows,
            'qr'      => self::qr($details, $locale, $currency),
        ];
    }

    /**
     * The plain value to put on the clipboard: the IBAN without spaces,
     * the amount as a number with a decimal point, the reference as it is.
     */
    private static function copyValue(string $key, int|string $value): string
    {
        return match ($key) {
            'iban'         => str_replace(' ', '', (string) $value),
            'amount_gross' => intdiv((int) $value, 100) . '.' . str_pad((string) ((int) $value % 100), 2, '0', STR_PAD_LEFT),
            default        => (string) $value,
        };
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
