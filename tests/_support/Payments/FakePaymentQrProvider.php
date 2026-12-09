<?php

declare(strict_types=1);

namespace Tests\Support\Payments;

use IgniterShop\Payments\Contracts\PaymentQrProviderInterface;
use IgniterShop\Payments\Data\PaymentQrRequest;
use InvalidArgumentException;

/**
 * A payment QR standard for tests: the payload is the request's fields
 * joined with "|", so a test reads what the platform handed over. It does
 * not support the currency XTS (the ISO 4217 code reserved for testing).
 */
final class FakePaymentQrProvider implements PaymentQrProviderInterface
{
    public const string UNSUPPORTED_CURRENCY = 'XTS';

    public function supports(PaymentQrRequest $request): bool
    {
        return $request->isPayable() && $request->currency !== self::UNSUPPORTED_CURRENCY;
    }

    public function payload(PaymentQrRequest $request): string
    {
        if (! $this->supports($request)) {
            throw new InvalidArgumentException('The fake payment QR does not support this payment.');
        }

        return implode('|', [
            'FAKEQR',
            $request->iban,
            $request->bic,
            (string) $request->amount,
            $request->currency,
            $request->reference,
            $request->beneficiary,
            $request->note,
        ]);
    }

    public function label(string $locale): string
    {
        return 'Fake payment QR label (' . $locale . ')';
    }

    public function caption(string $locale): string
    {
        return 'Scan the fake payment QR (' . $locale . ')';
    }
}
