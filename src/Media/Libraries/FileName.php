<?php

declare(strict_types=1);

namespace IgniterShop\Media\Libraries;

use Normalizer;

/**
 * File names as people see them: cleaned for storing, made into a URL
 * segment, and put into a Content-Disposition header.
 *
 * @internal
 */
final class FileName
{
    /**
     * An uploaded name made safe to keep and show: no path, no control or
     * bidirectional characters, at most 255 bytes, never empty.
     */
    public static function clean(string $name, string $fallback = 'file'): string
    {
        // Only the last part of a path (C:\Users\…\a.pdf or ../../a.pdf)
        $name  = str_replace('\\', '/', $name);
        $slash = strrpos($name, '/');
        $name  = $slash === false ? $name : substr($name, $slash + 1);

        if (class_exists(Normalizer::class)) {
            $name = (string) Normalizer::normalize($name, Normalizer::FORM_C);
        }

        // Whitespace as single spaces, then no control characters or ones
        // that reverse text ("fdp.exe")
        $name = (string) preg_replace('/\s+/u', ' ', $name);
        $name = trim((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $name), ' .');

        if ($name === '' || mb_check_encoding($name, 'UTF-8') === false) {
            return $fallback;
        }

        // Keep the extension when shortening
        if (strlen($name) > 255) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $suffix    = $extension === '' ? '' : '.' . $extension;
            $name      = mb_strcut($name, 0, 255 - strlen($suffix), 'UTF-8') . $suffix;
        }

        return $name;
    }

    /**
     * The name as a URL segment: lowercase ASCII words joined by dashes,
     * the extension kept ("Návod na použitie.PDF" => "navod-na-pouzitie.pdf").
     */
    public static function slug(string $name): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $base      = $extension === '' ? $name : substr($name, 0, -strlen($extension) - 1);

        $ascii = function_exists('transliterator_transliterate')
            ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $base)
            : strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base));

        $slug      = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        $slug      = $slug === '' ? 'file' : substr($slug, 0, 100);
        $extension = (string) preg_replace('/[^a-z0-9]/', '', $extension);

        return $extension === '' ? $slug : $slug . '.' . $extension;
    }

    /**
     * A Content-Disposition header value (RFC 6266): an ASCII fallback in
     * `filename` and the real name in `filename*` (RFC 5987, UTF-8).
     */
    public static function contentDisposition(string $name, bool $inline): string
    {
        $name     = self::clean($name);
        $fallback = (string) preg_replace('/[^\x20-\x7E]/', '_', self::ascii($name));
        $fallback = str_replace(['\\', '"'], ['_', '_'], $fallback);

        return sprintf("%s; filename=\"%s\"; filename*=UTF-8''%s", $inline ? 'inline' : 'attachment', $fallback, rawurlencode($name));
    }

    /**
     * The name in plain ASCII, accents dropped ("Návod.pdf" => "Navod.pdf").
     */
    private static function ascii(string $name): string
    {
        if (function_exists('transliterator_transliterate')) {
            return (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $name);
        }

        return (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
    }
}
