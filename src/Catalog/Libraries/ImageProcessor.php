<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use CodeIgniter\Images\Handlers\BaseHandler;
use Config\Services;
use finfo;
use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Core\Libraries\ImageScaler;
use RuntimeException;
use Throwable;

/**
 * Turns an upload into stored image files, for products, categories and
 * anything else with pictures (the paths and sizes come from the config).
 *
 * An upload is never trusted or kept. Its real type is read from its
 * content (finfo) and must be JPEG, PNG or WebP; its size and dimensions
 * are limited; then GD decodes it and writes new files under random names:
 * the original (turned upright, metadata dropped) outside the web root, and
 * the JPEG and WebP renditions inside it. Re-encoding strips EXIF (GPS,
 * camera) and anything appended to or hidden in the file.
 *
 * @internal
 */
final readonly class ImageProcessor
{
    /**
     * Accepted types by MIME type (from the content, not the name).
     *
     * @var array<string, array{type: int, extension: string}>
     */
    public const array TYPES = [
        'image/jpeg' => ['type' => IMAGETYPE_JPEG, 'extension' => 'jpg'],
        'image/png'  => ['type' => IMAGETYPE_PNG, 'extension' => 'png'],
        'image/webp' => ['type' => IMAGETYPE_WEBP, 'extension' => 'webp'],
    ];

    private ImageRenditions $renditions;

    public function __construct(private ProductImages $config)
    {
        $this->renditions = new ImageRenditions($config);
    }

    /**
     * Whether GD can read and write WebP here.
     */
    public static function supportsWebp(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromwebp') && (imagetypes() & IMG_WEBP) !== 0;
    }

    /**
     * Checks an upload and writes its files. Nothing is left behind when it
     * fails.
     *
     * @param string $file a readable file, e.g. UploadedFile::getTempName() after isValid()
     *
     * @return array{path: string, width: int, height: int, hasWebp: bool, files: list<string>}
     *
     * @throws CatalogValidationException
     */
    public function store(string $file): array
    {
        $type    = $this->inspect($file);
        $path    = self::randomPath();
        $hasWebp = self::supportsWebp();
        $written = [];

        try {
            [$width, $height] = $this->writeFiles($file, $type, $path, $hasWebp, $written);
        } catch (Throwable $e) {
            self::unlinkAll($written);
            log_message('error', 'Image processing failed: {message}', ['message' => $e->getMessage()]);

            throw self::refused('unreadable');
        }

        return ['path' => $path, 'width' => $width, 'height' => $height, 'hasWebp' => $hasWebp, 'files' => $written];
    }

    /**
     * Every file written for an image: its original and its renditions.
     *
     * @return list<string>
     */
    public function filesOf(string $path, int $width): array
    {
        $files = $this->renditions->publicFiles($path, $width);

        foreach (self::TYPES as $type) {
            $files[] = $this->originalFile($path, $type['extension']);
        }

        return $files;
    }

    /**
     * The stored original of an image, or null when it is missing.
     */
    public function originalOf(string $path): ?string
    {
        foreach (self::TYPES as $type) {
            $file = $this->originalFile($path, $type['extension']);

            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * @param list<string> $files
     */
    public static function unlinkAll(array $files): void
    {
        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Checks an upload and returns its type.
     *
     * @return array{type: int, extension: string}
     *
     * @throws CatalogValidationException
     */
    private function inspect(string $file): array
    {
        $size = is_file($file) ? filesize($file) : false;

        if ($size === false || $size === 0) {
            throw self::refused('missing');
        }

        if ($size > $this->config->maxBytes) {
            throw self::refused('tooLarge', [number_format($this->config->maxBytes / 1024 / 1024, 0)]);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
        $type = is_string($mime) ? (self::TYPES[$mime] ?? null) : null;

        if ($type === null || ($type['type'] === IMAGETYPE_WEBP && ! self::supportsWebp())) {
            throw self::refused('type');
        }

        $info = @getimagesize($file);

        if ($info === false || $info[2] !== $type['type'] || $info[0] < 1 || $info[1] < 1) {
            throw self::refused('type');
        }

        if ($info[0] > $this->config->maxSide || $info[1] > $this->config->maxSide || $this->config->maxPixels < $info[0] * $info[1]) {
            throw self::refused('dimensions', [$this->config->maxSide, round($this->config->maxPixels / 1_000_000, 1)]);
        }

        return $type;
    }

    /**
     * Writes the original and the renditions of an inspected upload.
     *
     * @param array{type: int, extension: string} $type
     * @param list<string>                        $written every file written, for cleaning up after a failure
     *
     * @return array{int, int} width and height of the processed original
     */
    private function writeFiles(string $file, array $type, string $path, bool $hasWebp, array &$written): array
    {
        $original = $this->originalFile($path, $type['extension']);
        $this->makeDirectory(dirname($original));
        $written[] = $original;
        $this->writeOriginal($file, $type['type'], $original);

        [$width, $height] = $this->dimensions($original);

        $formats = [ImageRenditions::JPEG => [IMAGETYPE_JPEG, $this->config->jpegQuality]];

        if ($hasWebp) {
            $formats[ImageRenditions::WEBP] = [IMAGETYPE_WEBP, $this->config->webpQuality];
        }

        foreach ($this->renditions->widths($width) as $renditionWidth) {
            $renditionHeight = ImageRenditions::heightFor($renditionWidth, $width, $height);

            foreach ($formats as $extension => [$format, $quality]) {
                $target = $this->renditions->publicFile($path, $renditionWidth, $extension);
                $this->makeDirectory(dirname($target));
                $written[] = $target;
                $this->writeRendition($original, $type['type'], $renditionWidth, $renditionHeight, $format, $target, $quality);
            }
        }

        return [$width, $height];
    }

    /**
     * Decodes the upload and writes it again: upright, in its own format,
     * without metadata. Quality below 100 makes CI4 always re-encode (at 100
     * it would copy the file as it is).
     */
    private function writeOriginal(string $file, int $type, string $target): void
    {
        $image = $this->imageHandler()->withFile($file);

        // Before turning it upright, so the turn works at the kept size.
        ImageScaler::fit($image, $this->config->originalMaxSide);

        if ($type === IMAGETYPE_JPEG) {
            $image->reorient(true);
        }

        $image->save($target, min(99, $this->config->originalQuality));
    }

    private function writeRendition(string $original, int $sourceType, int $width, int $height, int $format, string $target, int $quality): void
    {
        $image = $this->imageHandler()->withFile($original);

        // Resize first, so flattening makes its second buffer at the
        // rendition's size, not at the original's.
        ImageScaler::resize($image, $width, $height);

        // JPEG has no transparency: put a transparent PNG or WebP on white.
        if ($format === IMAGETYPE_JPEG && $sourceType !== IMAGETYPE_JPEG) {
            $image->flatten();
        }

        if ($format !== $sourceType) {
            $image->convert($format);
        }

        if (! $image->save($target, min(99, $quality))) {
            throw new RuntimeException('Could not write ' . basename($target));
        }
    }

    /**
     * @return array{int, int}
     */
    private function dimensions(string $file): array
    {
        $info = getimagesize($file);

        if ($info === false) {
            throw new RuntimeException('Could not read the processed original');
        }

        return [$info[0], $info[1]];
    }

    /**
     * @return BaseHandler<object>
     */
    private function imageHandler(): BaseHandler
    {
        /** @var BaseHandler<object> */
        return Services::image('gd', null, false);
    }

    private function originalFile(string $path, string $extension): string
    {
        return rtrim($this->config->originalsPath, '/') . '/' . $path . '.' . $extension;
    }

    private function makeDirectory(string $directory): void
    {
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create ' . $directory);
        }
    }

    /**
     * "ab/ab12…": 32 random hex characters, sharded by the first two.
     */
    private static function randomPath(): string
    {
        $name = bin2hex(random_bytes(16));

        return substr($name, 0, 2) . '/' . $name;
    }

    /**
     * @param list<float|int|string> $params
     */
    private static function refused(string $reason, array $params = []): CatalogValidationException
    {
        return CatalogValidationException::withErrors(['images' => lang('Catalog.images.errors.' . $reason, $params)]);
    }
}
