<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Libraries;

use IgniterShop\Payments\Config\Payments;
use IgniterShop\Payments\Contracts\PaymentQrProviderInterface;
use IgniterShop\Payments\Data\PaymentQr;
use IgniterShop\Payments\Data\PaymentQrRequest;
use InvalidArgumentException;

/**
 * The payment QR code of a bank transfer, from the first provider in
 * `Payments::$qrProviders` that supports it. Without a provider, or when
 * none supports the payment, there is no QR code and the customer pays
 * from the account details alone.
 *
 * @internal
 */
final class PaymentQrCodes
{
    /**
     * @var list<PaymentQrProviderInterface>
     */
    private array $providers = [];

    /**
     * @param list<class-string|PaymentQrProviderInterface>|null $providers classes or instances; `Payments::$qrProviders` by default
     *
     * @throws InvalidArgumentException when a listed class is not a provider
     */
    public function __construct(?array $providers = null)
    {
        foreach ($providers ?? config(Payments::class)->qrProviders as $provider) {
            if (is_string($provider)) {
                if (! is_a($provider, PaymentQrProviderInterface::class, true)) {
                    throw new InvalidArgumentException(sprintf('"%s" is not a payment QR provider.', $provider));
                }

                $provider = new $provider();
            }

            $this->providers[] = $provider;
        }
    }

    /**
     * The QR code for the payment with its texts in the given locale, or
     * null when no provider supports it.
     */
    public function for(PaymentQrRequest $request, string $locale): ?PaymentQr
    {
        if (! $request->isPayable()) {
            return null;
        }

        foreach ($this->providers as $provider) {
            if ($provider->supports($request)) {
                return new PaymentQr(
                    $provider->payload($request),
                    $provider->label($locale),
                    $provider->caption($locale),
                    $provider::class,
                );
            }
        }

        return null;
    }
}
