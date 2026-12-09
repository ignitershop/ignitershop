<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Data;

use IgniterShop\Payments\Contracts\PaymentQrProviderInterface;
use IgniterShop\Payments\Libraries\QrImage;

/**
 * A payment QR code ready to show: the text of the code and the provider's
 * texts for it, in the locale it was asked for.
 */
final readonly class PaymentQr
{
    /**
     * @param string                                   $payload  text of the QR code
     * @param string                                   $label    accessible name of the image
     * @param string                                   $caption  text shown next to the code
     * @param class-string<PaymentQrProviderInterface> $provider the provider that wrote the payload
     */
    public function __construct(
        public string $payload,
        public string $label,
        public string $caption,
        public string $provider,
    ) {
    }

    /**
     * Inline SVG for a web page, sized by CSS classes.
     */
    public function svg(string $class = ''): string
    {
        return QrImage::svg($this->payload, $this->label, $class);
    }

    /**
     * PNG bytes for e-mails and PDFs. Needs QrImage::canRenderPng().
     */
    public function png(int $size = 240): string
    {
        return QrImage::png($this->payload, $size);
    }
}
