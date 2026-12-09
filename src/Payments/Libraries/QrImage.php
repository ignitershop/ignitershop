<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Libraries;

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\Result\SvgResult;
use Endroid\QrCode\Writer\SvgWriter;
use UnexpectedValueException;

/**
 * Draws a text as a QR code. The same for every payment QR standard, so
 * providers only write the text.
 *
 * @internal
 */
final class QrImage
{
    /**
     * The QR as an inline SVG element without width, height or style, so
     * classes size it and the CSP needs no exception.
     *
     * @param string $label accessible name of the image
     */
    public static function svg(string $payload, string $label, string $class = ''): string
    {
        $result = (new SvgWriter())->write(self::qrCode($payload), null, null, [
            SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION      => true,
            SvgWriter::WRITER_OPTION_EXCLUDE_SVG_WIDTH_AND_HEIGHT => true,
        ]);

        if (! $result instanceof SvgResult) {
            throw new UnexpectedValueException('The SVG writer returned no SVG.');
        }

        $svg = $result->getXml();
        $svg->addAttribute('role', 'img');
        $svg->addAttribute('aria-label', $label);
        $svg->addAttribute('focusable', 'false');

        if ($class !== '') {
            $svg->addAttribute('class', $class);
        }

        return trim($result->getString());
    }

    /**
     * The QR as PNG bytes, for e-mails and PDFs: many mail clients block
     * SVG.
     */
    public static function png(string $payload, int $size = 240): string
    {
        return (new PngWriter())->write(self::qrCode($payload, $size))->getString();
    }

    /**
     * Whether png() can run: the PNG writer needs ext-gd.
     */
    public static function canRenderPng(): bool
    {
        return extension_loaded('gd');
    }

    private static function qrCode(string $payload, int $size = 240): QrCode
    {
        // The margin (pixels) keeps a quiet zone around the code for scanners.
        return new QrCode(
            data: $payload,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: intdiv($size, 12),
        );
    }
}
