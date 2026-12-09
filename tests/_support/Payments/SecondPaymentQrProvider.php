<?php

declare(strict_types=1);

namespace Tests\Support\Payments;

use IgniterShop\Payments\Contracts\PaymentQrProviderInterface;
use IgniterShop\Payments\Data\PaymentQrRequest;

/**
 * A second payment QR standard for tests, which supports every payable
 * request: what is left for it shows the order of preference.
 */
final class SecondPaymentQrProvider implements PaymentQrProviderInterface
{
    public function supports(PaymentQrRequest $request): bool
    {
        return $request->isPayable();
    }

    public function payload(PaymentQrRequest $request): string
    {
        return 'SECOND|' . $request->iban . '|' . $request->amount . '|' . $request->currency;
    }

    public function label(string $locale): string
    {
        return 'Second payment QR label';
    }

    public function caption(string $locale): string
    {
        return 'Scan the second payment QR';
    }
}
