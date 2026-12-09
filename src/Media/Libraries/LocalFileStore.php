<?php

declare(strict_types=1);

namespace IgniterShop\Media\Libraries;

use IgniterShop\Media\Config\Media as MediaConfig;
use IgniterShop\Media\Contracts\FileStoreInterface;
use Override;
use RuntimeException;

/**
 * Files on the local disk, under Config\Media::$path (outside the web
 * root). Keys look like `3f/a9/3fa9…c2.pdf`: 32 random hex characters,
 * the extension of the detected type, and two levels of directories from
 * the name so no directory grows too large.
 *
 * A key that does not have exactly that shape is refused, so a key can
 * never point outside the store.
 */
readonly class LocalFileStore implements FileStoreInterface
{
    /**
     * The only shape a key may have.
     */
    public const string KEY_PATTERN = '/\A[0-9a-f]{2}\/[0-9a-f]{2}\/[0-9a-f]{32}\.[a-z0-9]{1,5}\z/';

    private string $root;

    public function __construct(?MediaConfig $config = null)
    {
        $config ??= config(MediaConfig::class);
        $this->root = rtrim($config->path, '/\\') . DIRECTORY_SEPARATOR;
    }

    #[Override]
    public function put(string $sourcePath, string $extension): string
    {
        if (preg_match('/\A[a-z0-9]{1,5}\z/', $extension) !== 1) {
            throw new RuntimeException('Invalid extension.');
        }

        $name = bin2hex(random_bytes(16));
        $key  = substr($name, 0, 2) . '/' . substr($name, 2, 2) . '/' . $name . '.' . $extension;
        $path = $this->path($key);
        $dir  = dirname($path);

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('The media directory cannot be created.');
        }

        if (! @copy($sourcePath, $path)) {
            throw new RuntimeException('The file cannot be stored.');
        }

        @chmod($path, 0644);

        return $key;
    }

    #[Override]
    public function exists(string $key): bool
    {
        return self::isKey($key) && is_file($this->path($key));
    }

    #[Override]
    public function size(string $key): int
    {
        $size = $this->exists($key) ? filesize($this->path($key)) : false;

        if ($size === false) {
            throw new RuntimeException('The file is missing.');
        }

        return $size;
    }

    #[Override]
    public function lastModified(string $key): int
    {
        $time = $this->exists($key) ? filemtime($this->path($key)) : false;

        if ($time === false) {
            throw new RuntimeException('The file is missing.');
        }

        return $time;
    }

    #[Override]
    public function readStream(string $key)
    {
        $stream = $this->exists($key) ? @fopen($this->path($key), 'rb') : false;

        if ($stream === false) {
            throw new RuntimeException('The file is missing.');
        }

        return $stream;
    }

    #[Override]
    public function delete(string $key): void
    {
        if (! $this->exists($key)) {
            return;
        }

        @unlink($this->path($key));

        // Empty shard directories go too, never the root itself
        $dir = dirname($this->path($key));

        for ($level = 0; $level < 2; $level++) {
            if (! @rmdir($dir)) {
                break;
            }

            $dir = dirname($dir);
        }
    }

    public static function isKey(string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1;
    }

    /**
     * Where a key lives on disk.
     *
     * @throws RuntimeException for anything that is not a key
     */
    public function path(string $key): string
    {
        if (! self::isKey($key)) {
            throw new RuntimeException('Invalid media key.');
        }

        return $this->root . str_replace('/', DIRECTORY_SEPARATOR, $key);
    }
}
