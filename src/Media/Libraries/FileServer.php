<?php

declare(strict_types=1);

namespace IgniterShop\Media\Libraries;

use CodeIgniter\HTTP\RequestInterface;
use IgniterShop\Media\Contracts\FileStoreInterface;
use IgniterShop\Media\Entities\Media;
use RuntimeException;

/**
 * Builds the response for a stored file, the same for the public and the
 * staff address:
 *
 * - Content-Type is the type read from the content at upload, never
 *   guessed again, with `X-Content-Type-Options: nosniff`;
 * - shown inline only for the types in MediaTypes::INLINE, with the
 *   original name; `?download=1`, and every other type, is an attachment;
 * - a PDF may be framed by the shop itself (`frame-ancestors 'self'`, for
 *   the preview) and runs no script; anything else gets
 *   `sandbox; default-src 'none'` and may not be framed at all;
 * - ETag and Last-Modified answer a repeated request with 304, and a single
 *   `Range` gives 206 (video and audio players seek with it).
 *
 * @internal
 */
final readonly class FileServer
{
    /**
     * The file's own policy: no script, no plugin, no form, no framing.
     */
    public const string POLICY = "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; media-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'";

    /**
     * A PDF's policy. The built-in PDF viewer of some browsers can stop
     * working under `sandbox` or without plugins, so those are left out;
     * it still runs no script of the file's origin and may only be framed
     * by the shop.
     */
    public const string PDF_POLICY = "default-src 'none'; object-src 'self'; style-src 'unsafe-inline'; img-src 'self' data: blob:; frame-ancestors 'self'; base-uri 'none'; form-action 'none'";

    public function __construct(private FileStoreInterface $store)
    {
    }

    /**
     * @param string $cacheControl e.g. `public, max-age=3600` or `private, no-cache`
     *
     * @throws RuntimeException when the file is missing from the store
     */
    public function serve(Media $media, RequestInterface $request, bool $download, string $cacheControl): FileResponse
    {
        $size     = $this->store->size($media->file_key);
        $modified = $this->store->lastModified($media->file_key);
        $etag     = '"' . substr(hash('sha256', $media->public_id . ':' . $media->file_key . ':' . $size . ':' . $modified), 0, 32) . '"';
        $mime     = strtolower($media->mime);
        $inline   = ! $download && MediaTypes::isInline($mime);

        $response = new FileResponse($media->original_name);
        $response->setHeader('Content-Type', str_starts_with($mime, 'text/') ? $mime . '; charset=UTF-8' : $mime);
        $response->setHeader('Content-Disposition', FileName::contentDisposition($media->original_name, $inline));
        $response->setHeader('X-Content-Type-Options', 'nosniff');
        $response->setHeader('Content-Security-Policy', $mime === 'application/pdf' ? self::PDF_POLICY : self::POLICY);
        $response->setHeader('Cross-Origin-Resource-Policy', 'same-origin');
        $response->setHeader('Accept-Ranges', 'bytes');
        $response->setHeader('ETag', $etag);
        $response->setHeader('Last-Modified', gmdate('D, d M Y H:i:s', $modified) . ' GMT');
        $response->removeHeader('Cache-Control')->setHeader('Cache-Control', $cacheControl);

        if (self::notModified($request, $etag, $modified)) {
            return $response->setStatusCode(304);
        }

        [$offset, $length] = [0, $size];
        $range             = $this->rangeOf($request, $etag, $modified, $size);

        if ($range === false) {
            $response->setHeader('Content-Range', 'bytes */' . $size);

            return $response->setStatusCode(416);
        }

        if ($range !== null) {
            [$offset, $length] = [$range[0], $range[1] - $range[0] + 1];
            $response->setStatusCode(206);
            $response->setHeader('Content-Range', sprintf('bytes %d-%d/%d', $range[0], $range[1], $size));
        }

        $response->setHeader('Content-Length', (string) $length);

        if (strtoupper($request->getMethod()) !== 'HEAD') {
            $response->setStream($this->store->readStream($media->file_key), $offset, $length);
        }

        return $response;
    }

    /**
     * The first and last byte asked for, null for the whole file, or false
     * for a range that cannot be served (416). Only one range is served;
     * a list of ranges or an outdated If-Range gets the whole file.
     *
     * @return array{0: int, 1: int}|false|null
     */
    public static function parseRange(string $header, int $size): array|false|null
    {
        $header = trim($header);

        if ($header === '' || ! str_starts_with(strtolower($header), 'bytes=') || str_contains($header, ',')) {
            return null;
        }

        if (preg_match('/\Abytes=(\d*)-(\d*)\z/i', $header, $match) !== 1 || ($match[1] === '' && $match[2] === '')) {
            return null;
        }

        if ($size === 0) {
            return false;
        }

        if ($match[1] === '') {
            // The last N bytes
            $suffix = (int) $match[2];

            return $suffix === 0 ? false : [max(0, $size - $suffix), $size - 1];
        }

        $first = (int) $match[1];
        $last  = $match[2] === '' ? $size - 1 : min((int) $match[2], $size - 1);

        if ($first >= $size || $first > $last) {
            return false;
        }

        return [$first, $last];
    }

    /**
     * @return array{0: int, 1: int}|false|null
     */
    private function rangeOf(RequestInterface $request, string $etag, int $modified, int $size): array|false|null
    {
        $ifRange = trim($request->getHeaderLine('If-Range'));

        if ($ifRange !== '' && $ifRange !== $etag && strtotime($ifRange) !== $modified) {
            return null;
        }

        return self::parseRange($request->getHeaderLine('Range'), $size);
    }

    private static function notModified(RequestInterface $request, string $etag, int $modified): bool
    {
        $ifNoneMatch = trim($request->getHeaderLine('If-None-Match'));

        if ($ifNoneMatch !== '') {
            $tags = array_map(static fn (string $tag): string => (string) preg_replace('/\AW\//', '', trim($tag)), explode(',', $ifNoneMatch));

            return in_array($etag, $tags, true) || in_array('*', $tags, true);
        }

        $ifModifiedSince = trim($request->getHeaderLine('If-Modified-Since'));
        $since           = $ifModifiedSince === '' ? false : strtotime($ifModifiedSince);

        return $since !== false && $modified <= $since;
    }
}
