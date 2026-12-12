<?php

declare(strict_types=1);

namespace Tests\Support\Shop;

use CodeIgniter\Config\Factories;
use IgniterShop\Shop\Config\SiteImages;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Files "uploaded" in a feature test: put into $_FILES (the superglobals
 * service) and accepted by UploadedFile::isValid() through the
 * is_uploaded_file() of uploaded_files.php. Pictures are written to a
 * throwaway folder under public/, removed by cleanUp().
 */
final class FakeUploads
{
    /**
     * @var array<string, true>
     */
    private static array $uploaded = [];

    private readonly string $root;
    private readonly string $folder;

    public function __construct()
    {
        $this->root   = WRITEPATH . 'tests-uploads/' . bin2hex(random_bytes(6)) . '/';
        $this->folder = 'media/tests-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->root, 0o755, true);

        $config       = new SiteImages();
        $config->path = $this->folder;
        Factories::injectMock('config', SiteImages::class, $config);
    }

    public static function isUploaded(string $path): bool
    {
        return isset(self::$uploaded[$path]);
    }

    /**
     * The folder under public/ the pictures go to in this test.
     */
    public function folder(): string
    {
        return $this->folder;
    }

    public function jpeg(int $width = 40, int $height = 30): string
    {
        $path  = $this->root . bin2hex(random_bytes(4)) . '.jpg';
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, (int) imagecolorallocate($image, 200, 120, 40));
        imagejpeg($image, $path, 90);

        return $path;
    }

    public function file(string $content, string $extension): string
    {
        $path = $this->root . bin2hex(random_bytes(4)) . '.' . $extension;
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * Sends files with the next request.
     *
     * @param array<string, array<array-key, mixed>|string> $files form name => local file, nested like the form names
     *                                                             (`['uploads' => ['logo' => $path]]`)
     */
    public function send(array $files): void
    {
        $entries = [];

        foreach ($files as $name => $value) {
            $entries[$name] = $this->entry($value);
        }

        $this->setFiles($entries);
    }

    /**
     * A raw $_FILES for the next request, for what send() cannot build
     * (a slot with no file chosen).
     *
     * @param array<string, mixed> $files
     */
    public function sendRaw(array $files): void
    {
        $this->setFiles($files);
    }

    public function cleanUp(): void
    {
        $this->setFiles([]);
        self::$uploaded = [];

        foreach ([$this->root, FCPATH . $this->folder] as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }

            rmdir($directory);
        }
    }

    /**
     * $_FILES of the next request, through the superglobals service.
     *
     * @param array<string, mixed> $files
     */
    private function setFiles(array $files): void
    {
        service('superglobals')->setFilesArray($files);
    }

    /**
     * The $_FILES entry of a nested value: PHP puts each attribute at the
     * top and the nesting below it (`name[uploads][logo]`).
     *
     * @param array<array-key, mixed>|string $value
     *
     * @return array<string, mixed>
     */
    private function entry(array|string $value): array
    {
        if (is_string($value)) {
            self::$uploaded[$value] = true;

            return ['name' => basename($value), 'type' => 'application/octet-stream', 'tmp_name' => $value, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($value)];
        }

        $entry = ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => []];

        foreach ($value as $key => $item) {
            if (! is_string($item) && ! is_array($item)) {
                continue;
            }

            foreach ($this->entry($item) as $attribute => $part) {
                $entry[$attribute][$key] = $part;
            }
        }

        return $entry;
    }
}
