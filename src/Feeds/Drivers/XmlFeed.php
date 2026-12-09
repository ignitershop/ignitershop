<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Drivers;

use IgniterShop\Feeds\Contracts\FeedInterface;
use Override;
use XMLWriter;

/**
 * Helpers shared by the XML feed formats. XMLWriter escapes &, < and > in
 * text itself; what it does not do is drop the characters XML 1.0 forbids
 * (control characters pasted into a description), which would make the
 * whole file unreadable.
 */
abstract class XmlFeed implements FeedInterface
{
    #[Override]
    public function contentType(): string
    {
        return 'application/xml; charset=UTF-8';
    }

    /**
     * Cents as a decimal string ("24.90"); money never goes through a float.
     */
    public static function decimal(int $cents): string
    {
        $sign  = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($cents, 100), $cents % 100);
    }

    /**
     * Text without the characters XML 1.0 does not allow, cut to a length.
     */
    public static function clean(string $text, ?int $maxLength = null): string
    {
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);
        $text = trim($text);

        return $maxLength === null ? $text : mb_substr($text, 0, $maxLength);
    }

    /**
     * Writes an element unless its value is empty.
     */
    protected function element(XMLWriter $xml, string $name, ?string $value, ?int $maxLength = null): void
    {
        if ($value === null) {
            return;
        }

        $value = self::clean($value, $maxLength);

        if ($value !== '') {
            $xml->writeElement($name, $value);
        }
    }
}
