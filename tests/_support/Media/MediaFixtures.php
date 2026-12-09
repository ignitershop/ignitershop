<?php

declare(strict_types=1);

namespace Tests\Support\Media;

use IgniterShop\Media\Config\Media as MediaConfig;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Files of every kind for upload tests, and a throwaway store for them.
 */
final readonly class MediaFixtures
{
    private string $root;

    public function __construct()
    {
        $this->root = WRITEPATH . 'tests-media/' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->root . 'in', 0755, true);
    }

    /**
     * A config storing files under this fixture's root.
     */
    public function config(): MediaConfig
    {
        $config       = new MediaConfig();
        $config->path = $this->root . 'store/';

        return $config;
    }

    public function root(): string
    {
        return $this->root;
    }

    public function storeRoot(): string
    {
        return $this->root . 'store/';
    }

    public function pdf(string $name = 'manual.pdf'): string
    {
        return $this->write($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    public function text(string $name = 'notes.txt', string $content = "Hello\nworld\n"): string
    {
        return $this->write($name, $content);
    }

    public function csv(string $name = 'prices.csv'): string
    {
        return $this->write($name, "name,price\nPen,1.20\nCup,3.40\n");
    }

    public function html(string $name = 'page.pdf'): string
    {
        return $this->write($name, '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>');
    }

    public function svg(string $name = 'logo.svg'): string
    {
        return $this->write($name, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    }

    public function mp4(string $name = 'clip.mp4'): string
    {
        return $this->write($name, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("\0", 64));
    }

    public function png(string $name = 'photo.png'): string
    {
        $image = imagecreatetruecolor(4, 4);
        $path  = $this->root . 'in/' . $name;
        imagepng($image, $path);

        return $path;
    }

    /**
     * A ZIP with the given entries (name => content), e.g. a minimal .docx.
     *
     * @param array<string, string> $entries
     */
    public function zip(string $name, array $entries): string
    {
        $path = $this->root . 'in/' . $name;
        $zip  = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($entries as $entry => $content) {
            $zip->addFromString($entry, $content);
        }

        $zip->close();

        return $path;
    }

    public function docx(string $name = 'sheet.docx'): string
    {
        return $this->zip($name, ['[Content_Types].xml' => '<?xml version="1.0"?><Types/>', 'word/document.xml' => '<w/>']);
    }

    /**
     * An old Office file: just the OLE signature and some padding.
     */
    public function ole(string $name = 'old.doc'): string
    {
        return $this->write($name, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 504));
    }

    public function write(string $name, string $content): string
    {
        $path = $this->root . 'in/' . $name;
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * @return list<string> every file in the store, relative to it
     */
    public function storedFiles(): array
    {
        $files = [];
        $root  = $this->storeRoot();

        if (! is_dir($root)) {
            return [];
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $files[] = substr((string) $file, strlen($root));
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
}
