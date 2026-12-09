<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Contracts;

use IgniterShop\Payments\Data\PaymentQrRequest;
use InvalidArgumentException;

/**
 * One standard of payment QR codes: the text a banking app reads from a
 * QR code to pre-fill a bank transfer (a national or regional standard).
 *
 * Providers are listed in `Payments::$qrProviders`; for each payment the
 * first one that supports it is used (PaymentQrCodes). The platform ships
 * none, so a shop shows no payment QR code until a country pack or the
 * installation registers one.
 *
 * A provider only writes the text of the code. Drawing it as an image is
 * the platform's job (QrImage), the same for every standard. A provider
 * has a constructor without required arguments and never calls the
 * network: it runs while the order page, an e-mail or an invoice is
 * rendered.
 */
interface PaymentQrProviderInterface
{
    /**
     * Whether this standard can express the payment: the account's
     * country, the currency, the amount, the lengths it allows. Never
     * throws.
     */
    public function supports(PaymentQrRequest $request): bool;

    /**
     * The text to put into the QR code.
     *
     * @throws InvalidArgumentException when supports() is false for the request
     */
    public function payload(PaymentQrRequest $request): string;

    /**
     * Accessible name of the image (alt text) in the given locale, e.g.
     * "QR code with the payment details".
     */
    public function label(string $locale): string;

    /**
     * Short text shown next to the code in the given locale, telling the
     * customer what to scan it with.
     */
    public function caption(string $locale): string;
}
