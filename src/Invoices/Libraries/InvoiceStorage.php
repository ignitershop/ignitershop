<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Entities\Invoice;
use RuntimeException;

/**
 * The PDF and XML files of the documents, under Invoices::$storagePath
 * (writable/, never public). Paths stored on the invoice are relative:
 * <year>/<number>.<extension>.
 *
 * @internal
 */
final readonly class InvoiceStorage
{
    private string $root;

    public function __construct(?InvoicesConfig $config = null)
    {
        $this->root = rtrim(($config ?? config(InvoicesConfig::class))->storagePath, '/\\');
    }

    public function relativePath(Invoice $invoice, string $extension): string
    {
        return $invoice->issued_at->format('Y') . '/' . $invoice->fileName($extension);
    }

    public function absolutePath(string $relativePath): string
    {
        // Paths come from the invoice row, which only this class fills in;
        // refuse anything that could leave the storage directory anyway.
        if (preg_match('#^\d{4}/[A-Za-z0-9]{1,20}\.(pdf|xml)$#', $relativePath) !== 1) {
            throw new RuntimeException(sprintf('Invalid invoice file path "%s".', $relativePath));
        }

        return $this->root . '/' . $relativePath;
    }

    public function exists(?string $relativePath): bool
    {
        return $relativePath !== null && is_file($this->absolutePath($relativePath));
    }

    /**
     * @throws RuntimeException when the file cannot be written
     */
    public function write(string $relativePath, string $contents): void
    {
        $path      = $this->absolutePath($relativePath);
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0o750, true) && ! is_dir($directory)) {
            throw new RuntimeException(sprintf('Cannot create the directory "%s".', $directory));
        }

        if (file_put_contents($path, $contents, LOCK_EX) !== strlen($contents)) {
            throw new RuntimeException(sprintf('Cannot write the file "%s".', $path));
        }
    }

    /**
     * @throws RuntimeException when the file cannot be read
     */
    public function read(string $relativePath): string
    {
        $contents = @file_get_contents($this->absolutePath($relativePath));

        if ($contents === false) {
            throw new RuntimeException(sprintf('Cannot read the invoice file "%s".', $relativePath));
        }

        return $contents;
    }
}
