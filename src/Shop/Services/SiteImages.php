<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

use CodeIgniter\Images\Handlers\BaseHandler;
use Config\Services;
use finfo;
use IgniterShop\Shop\Config\SiteImages as SiteImagesConfig;
use IgniterShop\Shop\Exceptions\SiteImageException;
use Throwable;

/**
 * Pictures of the shop's own pages uploaded in the admin: the home and
 * about page photos, the logos. They live in one folder under public/
 * (Config\SiteImages::$path) and a setting stores their path under public/,
 * like a path typed by hand, so the storefront and catalog:export treat
 * them as any other picture.
 *
 * An upload is never kept as it is. Its type is read from its content
 * (finfo, then getimagesize) and must be JPEG, PNG or WebP: SVG is refused,
 * as it can carry scripts. Size and dimensions are limited, then GD
 * decodes it and writes it again under a random name, which drops
 * metadata (EXIF, GPS) and anything appended to or hidden in the file.
 *
 * @internal
 */
final readonly class SiteImages
{
    /**
     * Accepted types by MIME type (read from the content, not the name).
     *
     * @var array<string, array{type: int, extension: string}>
     */
    public const array TYPES = [
        'image/jpeg' => ['type' => IMAGETYPE_JPEG, 'extension' => 'jpg'],
        'image/png'  => ['type' => IMAGETYPE_PNG, 'extension' => 'png'],
        'image/webp' => ['type' => IMAGETYPE_WEBP, 'extension' => 'webp'],
    ];

    /**
     * The folder when the configured one is not a safe path.
     */
    public const string DEFAULT_FOLDER = 'media/site/';

    private SiteImagesConfig $config;
    private string $publicPath;

    /**
     * @param string|null $publicPath the web root; default FCPATH
     */
    public function __construct(?SiteImagesConfig $config = null, ?string $publicPath = null)
    {
        $this->config     = $config ?? config(SiteImagesConfig::class);
        $this->publicPath = rtrim($publicPath ?? FCPATH, '/') . '/';
    }

    /**
     * The `accept` attribute of a file input.
     */
    public static function accept(): string
    {
        return implode(',', array_keys(self::TYPES));
    }

    /**
     * The folder under public/ with a trailing slash, e.g. `media/site/`.
     * Anything but lowercase letters, digits, `_`, `-` and `/` (or a `..`)
     * falls back to DEFAULT_FOLDER.
     */
    public function folder(): string
    {
        $folder = trim($this->config->path, '/');

        if (preg_match('#\A[a-z0-9][a-z0-9_-]*(/[a-z0-9][a-z0-9_-]*)*\z#', $folder) !== 1) {
            return self::DEFAULT_FOLDER;
        }

        return $folder . '/';
    }

    public function maxMegabytes(): string
    {
        return number_format($this->config->maxBytes / 1024 / 1024, 0);
    }

    /**
     * Checks an upload and writes it into the folder.
     *
     * @param string $file a readable file, e.g. UploadedFile::getTempName() after isValid()
     *
     * @return string the new picture's path under public/
     *
     * @throws SiteImageException with a message for the admin
     */
    public function store(string $file): string
    {
        $type   = $this->inspect($file);
        $path   = $this->folder() . bin2hex(random_bytes(16)) . '.' . $type['extension'];
        $target = $this->publicPath . $path;

        try {
            $this->makeDirectory(dirname($target));

            $image = $this->imageHandler()->withFile($file);

            if ($type['type'] === IMAGETYPE_JPEG) {
                $image->reorient(true);
            }

            // Below 100 CI4 always encodes again (at 100 it copies the file)
            if (! $image->save($target, max(1, min(99, $this->config->quality))) || ! is_file($target)) {
                throw new SiteImageException('not written');
            }
        } catch (Throwable $e) {
            if (is_file($target)) {
                @unlink($target);
            }

            log_message('error', 'Site image upload failed: {message}', ['message' => $e->getMessage()]);

            throw self::refused('unreadable');
        }

        return $path;
    }

    /**
     * Pictures in the folder, newest first, at most libraryLimit.
     *
     * @return list<array{path: string, url: string}>
     */
    public function library(): array
    {
        $directory = $this->publicPath . $this->folder();
        $found     = [];

        foreach (glob($directory . '*.{jpg,png,webp}', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file) && ! is_link($file)) {
                $found[basename($file)] = (int) filemtime($file);
            }
        }

        arsort($found);
        $pictures = [];

        foreach (array_slice(array_keys($found), 0, max(0, $this->config->libraryLimit)) as $name) {
            $path       = $this->folder() . $name;
            $pictures[] = ['path' => $path, 'url' => base_url($path)];
        }

        return $pictures;
    }

    /**
     * URL of a stored picture path for a preview, or null when the path is
     * not a picture that exists under public/.
     */
    public function previewUrl(string $path): ?string
    {
        $path = ltrim(trim($path), '/');

        if ($path === '' || preg_match(ContentSettings::IMAGE_PATTERN, $path) !== 1 || ! is_file($this->publicPath . $path)) {
            return null;
        }

        return base_url($path);
    }

    /**
     * @return array{type: int, extension: string}
     *
     * @throws SiteImageException
     */
    private function inspect(string $file): array
    {
        $size = is_file($file) ? filesize($file) : false;

        if ($size === false || $size === 0) {
            throw self::refused('missing');
        }

        if ($size > $this->config->maxBytes) {
            throw self::refused('tooLarge', [$this->maxMegabytes()]);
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
            throw self::refused('dimensions', [$this->config->maxSide]);
        }

        return $type;
    }

    private static function supportsWebp(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromwebp') && (imagetypes() & IMG_WEBP) !== 0;
    }

    /**
     * @return BaseHandler<object>
     */
    private function imageHandler(): BaseHandler
    {
        /** @var BaseHandler<object> */
        return Services::image('gd', null, false);
    }

    private function makeDirectory(string $directory): void
    {
        if (! is_dir($directory) && ! mkdir($directory, 0o755, true) && ! is_dir($directory)) {
            throw new SiteImageException('Could not create ' . $directory);
        }
    }

    /**
     * @param list<int|string> $params
     */
    private static function refused(string $reason, array $params = []): SiteImageException
    {
        return new SiteImageException(lang('Shop.siteImages.errors.' . $reason, $params));
    }
}
