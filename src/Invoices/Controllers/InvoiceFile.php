<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

/**
 * Streams a stored document file as a download, never cached by shared
 * caches. Callers check access first.
 */
class InvoiceFile
{
    public static function send(ResponseInterface $response, string $path, string $fileName, string $mime): ResponseInterface
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException(sprintf('Cannot read the invoice file "%s".', $path));
        }

        return $response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($contents);
    }
}
