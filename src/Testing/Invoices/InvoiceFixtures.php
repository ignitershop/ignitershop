<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Invoices;

use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Testing\SampleIban;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Invoice files in a temporary directory and seller settings that are
 * forgotten again after the test.
 */
trait InvoiceFixtures
{
    private ?string $originalStoragePath  = null;
    private ?string $temporaryStoragePath = null;

    /**
     * @var list<string>
     */
    private array $sellerKeys = [];

    protected function useTemporaryInvoiceStorage(): void
    {
        $config                     = config(InvoicesConfig::class);
        $this->originalStoragePath  = $config->storagePath;
        $this->temporaryStoragePath = sys_get_temp_dir() . '/invoices-test-' . bin2hex(random_bytes(6));
        $config->storagePath        = $this->temporaryStoragePath;
    }

    protected function restoreInvoiceStorage(): void
    {
        if ($this->originalStoragePath !== null) {
            config(InvoicesConfig::class)->storagePath = $this->originalStoragePath;
        }

        $path = $this->temporaryStoragePath;

        if ($path === null || ! is_dir($path)) {
            return;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($path);
    }

    /**
     * @param array<string, string> $values Seller.<key> => value
     */
    protected function setSeller(array $values): void
    {
        foreach ($values as $key => $value) {
            service('settings')->set('Seller.' . $key, $value);
            $this->sellerKeys[] = $key;
        }
    }

    protected function forgetSeller(): void
    {
        foreach (array_unique($this->sellerKeys) as $key) {
            service('settings')->forget('Seller.' . $key);
        }

        $this->sellerKeys = [];
    }

    /**
     * A VAT payer with all the IDs and a generated IBAN
     * (`setting('Seller.iban')`).
     */
    protected function vatPayerSeller(): void
    {
        $this->setSeller([
            'companyName' => 'Demo Ltd',
            'companyId'   => '12345678',
            'taxId'       => '2020123456',
            'vatId'       => 'SK2020123456',
            'street'      => 'Long Street 5',
            'city'        => 'Lakeside',
            'zip'         => '54321',
            'countryCode' => 'SK',
            'email'       => 'obchod@example.com',
            'iban'        => SampleIban::generate(),
            'bic'         => 'DEMODEFF',
        ]);
    }

    /**
     * Jobs on the e-mail queue: [job name, data].
     *
     * @return list<array{string, array<string, mixed>}>
     */
    protected function queuedMails(): array
    {
        return array_map(static function (array $row): array {
            $payload = json_decode((string) $row['payload'], true);

            return [(string) ($payload['job'] ?? ''), (array) ($payload['data'] ?? [])];
        }, db_connect()->table('queue_jobs')->where('queue', 'emails')->orderBy('id')->get()->getResultArray());
    }
}
