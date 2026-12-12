<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Libraries;

use CodeIgniter\Images\Handlers\BaseHandler;
use Config\Services;
use finfo;
use IgniterShop\Core\Libraries\ImageScaler;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Exceptions\ReturnsException;
use RuntimeException;
use Throwable;

/**
 * Complaint photos, the same way Catalog treats product images: an upload
 * is never trusted or kept. Its type is read from the content (finfo) and
 * must be JPEG, PNG or WebP; size and dimensions are limited; GD decodes it,
 * scales it down before any other step (so it never holds two full-size
 * copies) and writes a new JPEG (upright, without metadata) under a
 * random name in Returns::$photoPath, outside the web root. Only the admin
 * sees it, through a controller.
 *
 * @internal
 */
final readonly class ComplaintPhotos
{
    /**
     * @var array<string, int>
     */
    public const array TYPES = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png'  => IMAGETYPE_PNG,
        'image/webp' => IMAGETYPE_WEBP,
    ];

    private ReturnsConfig $config;

    public function __construct(?ReturnsConfig $config = null)
    {
        $this->config = $config ?? config(ReturnsConfig::class);
    }

    /**
     * The checks of store() that need no decoding: size, type from the
     * content and dimensions from the header.
     *
     * @param string $file a readable file, e.g. UploadedFile::getTempName() after isValid()
     *
     * @throws ReturnsException when the file is refused
     */
    public function check(string $file): void
    {
        $this->inspect($file);
    }

    /**
     * Checks and stores an uploaded photo.
     *
     * @param string $file a readable file, e.g. UploadedFile::getTempName() after isValid()
     *
     * @return string the stored path, relative to the photo directory ("ab/ab12….jpg")
     *
     * @throws ReturnsException when the file is refused
     */
    public function store(string $file): string
    {
        $type   = $this->inspect($file);
        $name   = bin2hex(random_bytes(16));
        $path   = substr($name, 0, 2) . '/' . $name . '.jpg';
        $target = $this->absolute($path);

        try {
            $directory = dirname($target);

            if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
                throw new RuntimeException('Could not create ' . $directory);
            }

            $image = $this->imageHandler()->withFile($file);

            // Scale down first: turning upright or flattening makes a second
            // buffer, which is then the stored size, not the upload's.
            ImageScaler::fit($image, $this->config->photoStoredSide);

            if ($type === IMAGETYPE_JPEG) {
                $image->reorient(true);
            } else {
                $image->flatten();
            }

            if ($type !== IMAGETYPE_JPEG) {
                $image->convert(IMAGETYPE_JPEG);
            }

            if (! $image->save($target, min(99, $this->config->photoQuality))) {
                throw new RuntimeException('Could not write the photo');
            }
        } catch (Throwable $e) {
            if (is_file($target)) {
                @unlink($target);
            }

            log_message('error', 'Complaint photo processing failed: {message}', ['message' => $e->getMessage()]);

            throw ReturnsException::forKey('photo', 'photoUnreadable');
        }

        return $path;
    }

    /**
     * The stored file of a path, or null when the path is not one this
     * class wrote or the file is gone.
     */
    public function file(?string $path): ?string
    {
        if ($path === null || preg_match('/\A[0-9a-f]{2}\/[0-9a-f]{32}\.jpg\z/', $path) !== 1) {
            return null;
        }

        $file = $this->absolute($path);

        return is_file($file) ? $file : null;
    }

    public function delete(?string $path): void
    {
        $file = $this->file($path);

        if ($file !== null) {
            @unlink($file);
        }
    }

    /**
     * @throws ReturnsException
     */
    private function inspect(string $file): int
    {
        $size = is_file($file) ? filesize($file) : false;

        if ($size === false || $size === 0) {
            throw ReturnsException::forKey('photo', 'photoMissing');
        }

        if ($size > $this->config->photoMaxBytes) {
            throw ReturnsException::withErrors(['photo' => lang('Returns.errors.photoTooLarge', [(int) round($this->config->photoMaxBytes / 1024 / 1024)])]);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
        $type = is_string($mime) ? (self::TYPES[$mime] ?? null) : null;

        if ($type === null || ($type === IMAGETYPE_WEBP && ! function_exists('imagecreatefromwebp'))) {
            throw ReturnsException::forKey('photo', 'photoType');
        }

        $info = @getimagesize($file);

        if ($info === false || $info[2] !== $type || $info[0] < 1 || $info[1] < 1) {
            throw ReturnsException::forKey('photo', 'photoType');
        }

        if ($info[0] > $this->config->photoMaxSide || $info[1] > $this->config->photoMaxSide || $this->config->photoMaxPixels < $info[0] * $info[1]) {
            throw ReturnsException::withErrors(['photo' => lang('Returns.errors.photoDimensions', [$this->config->photoMaxSide, round($this->config->photoMaxPixels / 1_000_000, 1)])]);
        }

        return $type;
    }

    private function absolute(string $path): string
    {
        return rtrim($this->config->photoPath, '/') . '/' . $path;
    }

    /**
     * @return BaseHandler<object>
     */
    private function imageHandler(): BaseHandler
    {
        /** @var BaseHandler<object> */
        return Services::image('gd', null, false);
    }
}
