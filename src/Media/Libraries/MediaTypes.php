<?php

declare(strict_types=1);

namespace IgniterShop\Media\Libraries;

use IgniterShop\Media\Config\Media as MediaConfig;
use NumberFormatter;
use ZipArchive;

/**
 * What a file is, decided from its content: which types are accepted, the
 * extension a stored file gets, how it is previewed and served, and its
 * icon.
 *
 * The client's file name never decides the type. It only tells apart
 * formats that share a container: an Office document is a ZIP (checked
 * for the parts of that format) or an OLE file, and a CSV may be read as
 * plain text.
 *
 * @internal
 */
final readonly class MediaTypes
{
    /**
     * Shown inline in the browser (preview); anything else is always sent
     * as a download. HTML, SVG and XML are never here: they could run
     * script on the shop's origin.
     */
    public const array INLINE = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'text/plain',
        'video/mp4',
        'video/webm',
        'audio/mpeg',
    ];

    /**
     * A type finfo reports for a container => the formats that use it,
     * with the client's extension picking one.
     *
     * @var array<string, list<string>>
     */
    private const array CONTAINERS = [
        'application/zip'           => ['docx', 'xlsx', 'pptx', 'odt', 'ods'],
        'application/octet-stream'  => ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'doc', 'xls', 'ppt'],
        'application/x-ole-storage' => ['doc', 'xls', 'ppt'],
        'application/cdfv2'         => ['doc', 'xls', 'ppt'],
        'text/plain'                => ['csv'],
    ];

    /**
     * The part that marks each ZIP-based format.
     *
     * @var array<string, string>
     */
    private const array ZIP_MARKERS = [
        'docx' => 'word/',
        'xlsx' => 'xl/',
        'pptx' => 'ppt/',
        'odt'  => 'application/vnd.oasis.opendocument.text',
        'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
    ];

    /**
     * Icon of each type (Tabler, outline).
     *
     * @var array<string, string>
     */
    private const array ICONS = [
        'application/pdf'                                                           => 'file-type-pdf',
        'image/jpeg'                                                                => 'file-type-jpg',
        'image/png'                                                                 => 'file-type-png',
        'image/svg+xml'                                                             => 'file-type-svg',
        'text/plain'                                                                => 'file-type-txt',
        'text/csv'                                                                  => 'file-type-csv',
        'application/msword'                                                        => 'file-type-doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'   => 'file-type-docx',
        'application/vnd.oasis.opendocument.text'                                   => 'file-type-doc',
        'application/vnd.ms-excel'                                                  => 'file-type-xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'         => 'file-type-xls',
        'application/vnd.oasis.opendocument.spreadsheet'                            => 'file-spreadsheet',
        'application/vnd.ms-powerpoint'                                             => 'file-type-ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'file-type-ppt',
        'application/zip'                                                           => 'file-type-zip',
        'text/html'                                                                 => 'file-type-html',
        'application/xml'                                                           => 'file-type-xml',
        'text/xml'                                                                  => 'file-type-xml',
    ];

    /**
     * @var array<string, string> accepted MIME type => extension
     */
    private array $accepted;

    public function __construct(?MediaConfig $config = null)
    {
        $config ??= config(MediaConfig::class);
        $allowed = array_filter(array_map(
            static fn (string $extension): string => strtolower(trim($extension)),
            explode(',', $config->allowed),
        ), static fn (string $extension): bool => $extension !== '');

        $this->accepted = array_filter(
            $config->types,
            static fn (string $extension): bool => in_array($extension, $allowed, true),
        );
    }

    /**
     * The accepted type of a file, or null when it is not accepted.
     *
     * @param string $detected        the MIME type finfo read from the content
     * @param string $clientExtension the extension of the name it came with
     * @param string $path            the file, to look inside a ZIP
     *
     * @return array{mime: string, extension: string}|null
     */
    public function resolve(string $detected, string $clientExtension, string $path = ''): ?array
    {
        $detected        = strtolower(trim($detected));
        $clientExtension = strtolower(trim($clientExtension));

        if (! in_array($clientExtension, self::CONTAINERS[$detected] ?? [], true)) {
            return isset($this->accepted[$detected]) ? ['mime' => $detected, 'extension' => $this->accepted[$detected]] : null;
        }

        $mime = array_search($clientExtension, $this->accepted, true);

        if (! is_string($mime)) {
            return isset($this->accepted[$detected]) ? ['mime' => $detected, 'extension' => $this->accepted[$detected]] : null;
        }

        if (isset(self::ZIP_MARKERS[$clientExtension]) && ! self::zipIs($path, $clientExtension)) {
            return null;
        }

        // An OLE file reported as plain octets is not trusted further
        if ($detected === 'application/octet-stream' && ! isset(self::ZIP_MARKERS[$clientExtension]) && ! self::isOle($path)) {
            return null;
        }

        return ['mime' => $mime, 'extension' => $clientExtension];
    }

    /**
     * Accepted extensions, for the upload hint and the `accept` attribute.
     *
     * @return list<string>
     */
    public function extensions(): array
    {
        return array_values(array_unique($this->accepted));
    }

    /**
     * The accepted MIME types, for the `accept` attribute of a file input.
     */
    public function acceptAttribute(): string
    {
        return implode(',', [...array_map(static fn (string $extension): string => '.' . $extension, $this->extensions()), ...array_keys($this->accepted)]);
    }

    /**
     * How a file is previewed: image, pdf, video, audio or file (none).
     */
    public static function kind(string $mime): string
    {
        $mime = strtolower($mime);

        return match (true) {
            $mime === 'application/pdf'                                                   => 'pdf',
            in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) => 'image',
            in_array($mime, ['video/mp4', 'video/webm'], true)                            => 'video',
            in_array($mime, ['audio/mpeg'], true)                                         => 'audio',
            default                                                                       => 'file',
        };
    }

    /**
     * Whether a file of this type may be shown in the browser rather than
     * downloaded.
     */
    public static function isInline(string $mime): bool
    {
        return in_array(strtolower($mime), self::INLINE, true);
    }

    /**
     * The Tabler icon of a type (`file-type-pdf`, …), a family icon
     * (`photo`, `movie`, `music`) or `file` for anything else.
     */
    public static function icon(string $mime): string
    {
        $mime = strtolower(trim($mime));

        return self::ICONS[$mime] ?? match (true) {
            str_starts_with($mime, 'image/') => 'photo',
            str_starts_with($mime, 'video/') => 'movie',
            str_starts_with($mime, 'audio/') => 'music',
            str_starts_with($mime, 'text/')  => 'file-text',
            default                          => 'file',
        };
    }

    /**
     * A size for people: "820 B", "14 kB", "1,2 MB" (decimal units, the
     * number in the locale's format).
     */
    public static function formatSize(int $bytes, ?string $locale = null): string
    {
        $units = ['B', 'kB', 'MB', 'GB', 'TB'];
        $value = (float) max(0, $bytes);
        $unit  = 0;

        while ($value >= 1000 && $unit < count($units) - 1) {
            $value /= 1000;
            $unit++;
        }

        $formatter = new NumberFormatter($locale ?? service('request')->getLocale(), NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $unit === 0 || $value >= 10 ? 0 : 1);

        return $formatter->format($value) . "\u{a0}" . $units[$unit];
    }

    /**
     * Whether a ZIP file holds the parts of the given Office or
     * OpenDocument format.
     */
    private static function zipIs(string $path, string $extension): bool
    {
        if ($path === '' || ! class_exists(ZipArchive::class)) {
            return false;
        }

        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            $marker = self::ZIP_MARKERS[$extension];

            // OpenDocument: a `mimetype` entry naming the format
            if (str_starts_with($marker, 'application/')) {
                return $zip->getFromName('mimetype') === $marker;
            }

            if ($zip->locateName('[Content_Types].xml') === false) {
                return false;
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);

                if (is_string($name) && str_starts_with($name, $marker)) {
                    return true;
                }
            }

            return false;
        } finally {
            $zip->close();
        }
    }

    /**
     * Whether a file starts with the OLE compound file signature (old
     * .doc, .xls, .ppt).
     */
    private static function isOle(string $path): bool
    {
        $handle = $path === '' ? false : @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = (string) fread($handle, 8);
        fclose($handle);

        return $head === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
    }
}
