<?php

declare(strict_types=1);

namespace Tests\Support\Catalog;

use GdImage;
use IgniterShop\Catalog\Config\ProductImages;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Image files for upload tests and a throwaway storage for the results.
 */
final readonly class ImageFixtures
{
    private string $root;

    public function __construct()
    {
        $this->root = WRITEPATH . 'tests-media/' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->root . 'in', 0755, true);
    }

    /**
     * A config storing originals and renditions under this fixture's root.
     */
    public function config(): ProductImages
    {
        $config                = new ProductImages();
        $config->originalsPath = $this->root . 'originals/';
        $config->publicPath    = $this->root . 'public/';

        return $config;
    }

    public function root(): string
    {
        return $this->root;
    }

    public function jpeg(int $width, int $height, string $name = 'photo.jpg'): string
    {
        $path = $this->root . 'in/' . $name;
        imagejpeg($this->canvas($width, $height), $path, 90);

        return $path;
    }

    /**
     * A PNG with a transparent half.
     */
    public function png(int $width, int $height, string $name = 'photo.png'): string
    {
        $image = $this->canvas($width, $height);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));

        $path = $this->root . 'in/' . $name;
        imagepng($image, $path);

        return $path;
    }

    /**
     * A small PNG whose header claims the given size: what a highly
     * compressed huge image looks like before it is decoded.
     */
    public function pngClaiming(int $width, int $height): string
    {
        $png = file_get_contents($this->png(4, 4, 'small.png'));

        if ($png === false) {
            throw new RuntimeException('Fixture PNG missing');
        }

        // IHDR data starts at byte 16 (width, height); its CRC covers type and data.
        $ihdr = substr($png, 12, 4) . pack('NN', $width, $height) . substr($png, 24, 5);
        $png  = substr($png, 0, 12) . $ihdr . pack('N', crc32($ihdr)) . substr($png, 33);
        $path = $this->root . 'in/huge.png';

        file_put_contents($path, $png);

        return $path;
    }

    /**
     * A JPEG with an EXIF block: camera make, a GPS-like note and the
     * given orientation (6 = rotate 90° clockwise to view).
     */
    public function jpegWithExif(int $width, int $height, int $orientation, string $make): string
    {
        $plain = file_get_contents($this->jpeg($width, $height, 'plain.jpg'));

        if ($plain === false) {
            throw new RuntimeException('Fixture JPEG missing');
        }

        // TIFF, little endian: IFD0 with Make (ASCII) and Orientation (SHORT).
        $makeData = $make . "\0";
        $entries  = 2;
        $ifdSize  = 2 + $entries * 12 + 4;
        $dataAt   = 8 + $ifdSize;

        $tiff = 'II' . pack('v', 42) . pack('V', 8)
            . pack('v', $entries)
            . pack('vvVV', 0x010F, 2, strlen($makeData), $dataAt)
            . pack('vvV', 0x0112, 3, 1) . pack('vv', $orientation, 0)
            . pack('V', 0)
            . $makeData;

        $app1 = "Exif\0\0" . $tiff;
        $path = $this->root . 'in/exif.jpg';

        file_put_contents($path, "\xFF\xD8\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($plain, 2));

        return $path;
    }

    /**
     * A PNG cut off halfway: its type and header pass every check that
     * reads no pixels, but it cannot be decoded.
     */
    public function truncatedPng(int $width, int $height): string
    {
        $image = $this->canvas($width, $height);

        for ($x = 0; $x < $width; $x++) {
            imagesetpixel($image, $x, $x % $height, random_int(0, 0xFFFFFF));
        }

        $path = $this->root . 'in/truncated.png';
        imagepng($image, $path);
        $png = (string) file_get_contents($path);
        file_put_contents($path, substr($png, 0, intdiv(strlen($png), 2)));

        return $path;
    }

    /**
     * A PHP script under an image name.
     */
    public function phpRenamedAsJpeg(): string
    {
        $path = $this->root . 'in/shell.jpg';
        file_put_contents($path, "<?php echo 'pwned'; system(\$_GET['c'] ?? '');\n");

        return $path;
    }

    /**
     * A real JPEG with PHP code appended after the image data.
     */
    public function jpegWithPhpPayload(): string
    {
        $path = $this->jpeg(400, 300, 'polyglot.jpg');
        file_put_contents($path, "<?php system(\$_GET['c']); ?>", FILE_APPEND);

        return $path;
    }

    /**
     * @return list<string> every file under the storage, relative to the root
     */
    public function storedFiles(): array
    {
        $files = [];

        foreach (['originals', 'public'] as $directory) {
            if (! is_dir($this->root . $directory)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root . $directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                $files[] = substr((string) $file, strlen($this->root));
            }
        }

        sort($files);

        return $files;
    }

    public function cleanUp(): void
    {
        if (! is_dir($this->root)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir((string) $item) : unlink((string) $item);
        }

        rmdir($this->root);
        @rmdir(dirname($this->root));
    }

    private function canvas(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);

        if ($image === false) {
            throw new RuntimeException('GD could not create an image');
        }

        imagefilledrectangle($image, 0, 0, $width, $height, (int) imagecolorallocate($image, 180, 120, 60));
        imagefilledrectangle($image, 0, 0, intdiv($width, 4), intdiv($height, 4), (int) imagecolorallocate($image, 20, 60, 160));

        return $image;
    }
}
