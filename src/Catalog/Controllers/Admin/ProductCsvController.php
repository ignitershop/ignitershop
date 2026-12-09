<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Catalog\Config\ProductCsv;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Services\ProductCsvImport;

/**
 * Price, stock and status from a CSV file, in two steps: the upload is
 * checked and shown as a preview of the changes, then applied. Between
 * the two the file waits under a random name (ProductCsv::$uploadPath);
 * only the session that uploaded it knows the name.
 */
class ProductCsvController extends AdminController
{
    private const string SESSION_KEY = 'catalogCsvImport';

    /**
     * Files left behind by a preview that was never applied are removed
     * after this many seconds.
     */
    private const int STALE_AFTER = 86_400;

    public function upload(): string
    {
        return $this->uploadForm();
    }

    /**
     * Step 1: checks the file and shows what it would change.
     */
    public function preview(): string
    {
        $config = config(ProductCsv::class);
        $rules  = [
            'csv_file' => [
                'label' => lang('Catalog.admin.csv.file'),
                'rules' => 'uploaded[csv_file]|max_size[csv_file,' . intdiv($config->maxBytes, 1024) . ']|ext_in[csv_file,csv,txt]',
            ],
        ];

        if (! $this->validate($rules)) {
            return $this->uploadForm($this->validator->getErrors());
        }

        $file    = $this->request->getFile('csv_file');
        $content = $file === null ? false : file_get_contents($file->getTempName());

        if ($content === false) {
            return $this->uploadForm(['csv_file' => lang('Catalog.admin.csv.errors.empty')]);
        }

        try {
            $changes = (new ProductCsvImport($config))->preview($content);
        } catch (CatalogValidationException $e) {
            return $this->uploadForm(['csv_file' => implode(' ', $e->getErrors())]);
        }

        $token = $this->store($config, $content);
        session()->set(self::SESSION_KEY, $token);

        $withErrors = array_filter($changes, static fn (array $change): bool => $change['errors'] !== []);
        $changed    = array_filter($changes, static fn (array $change): bool => $change['errors'] === [] && ($change['price'] !== null || $change['stock'] !== null || $change['status'] !== null));

        return view('IgniterShop\Catalog\Views\Admin\products\import_preview', [
            'token'      => $token,
            'rows'       => [...$withErrors, ...$changed],
            'total'      => count($changes),
            'errorCount' => count($withErrors),
            'changed'    => count($changed),
        ]);
    }

    /**
     * Step 2: applies the previewed file in one transaction.
     */
    public function apply(): RedirectResponse
    {
        $config  = config(ProductCsv::class);
        $token   = $this->postString('token');
        $session = session(self::SESSION_KEY);
        $file    = rtrim($config->uploadPath, '/') . '/' . $token . '.csv';

        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1 || ! is_string($session) || ! hash_equals($session, $token) || ! is_file($file)) {
            return $this->failure('admin-catalog-products-import', lang('Catalog.admin.csv.expired'));
        }

        $content = (string) file_get_contents($file);
        session()->remove(self::SESSION_KEY);
        @unlink($file);

        try {
            $userId = auth()->id();
            $counts = (new ProductCsvImport($config))->apply($content, $userId === null ? null : (int) $userId);
        } catch (CatalogValidationException $e) {
            return $this->failure('admin-catalog-products-import', implode(' ', $e->getErrors()));
        }

        return $this->success('admin-catalog-products', lang('Catalog.admin.csv.applied', [$counts['variants'], $counts['products'], $counts['skipped']]));
    }

    /**
     * @param array<string, string> $errors
     */
    private function uploadForm(array $errors = []): string
    {
        $config = config(ProductCsv::class);

        return view('IgniterShop\Catalog\Views\Admin\products\import', [
            'errors'  => $errors,
            'maxMb'   => max(1, intdiv($config->maxBytes, 1024 * 1024)),
            'maxRows' => $config->maxRows,
        ]);
    }

    /**
     * Keeps the uploaded file for step 2 and returns its random name.
     */
    private function store(ProductCsv $config, string $content): string
    {
        $directory = rtrim($config->uploadPath, '/') . '/';

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        foreach (glob($directory . '*.csv') ?: [] as $old) {
            if (filemtime($old) < time() - self::STALE_AFTER) {
                @unlink($old);
            }
        }

        $token = bin2hex(random_bytes(16));
        file_put_contents($directory . $token . '.csv', $content);

        return $token;
    }
}
