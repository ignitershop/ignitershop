<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Orders;

use CodeIgniter\Config\Services;
use Config\Encryption;

/**
 * Signed order URLs need an encryption key, which the test environment
 * does not have. Sets one for the test and restores the original after.
 */
trait SignsUrls
{
    private ?string $originalKey = null;

    protected function useSigningKey(): void
    {
        $config            = config(Encryption::class);
        $this->originalKey = $config->key;
        $config->key       = 'test-key-for-signed-order-urls-0123456789';

        Services::resetSingle('signedurl');
    }

    protected function restoreSigningKey(): void
    {
        config(Encryption::class)->key = (string) $this->originalKey;

        Services::resetSingle('signedurl');
    }

    /**
     * A signed URL as a path FeatureTestTrait can request.
     */
    protected function relativeUrl(string $url): string
    {
        return ltrim(substr($url, strlen(rtrim(base_url(), '/'))), '/');
    }
}
