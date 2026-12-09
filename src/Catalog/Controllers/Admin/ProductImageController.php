<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Services\ProductImageService;

/**
 * Photos of a product, managed from its edit page: upload, alt text,
 * variant, order and delete. ProductImageService checks and processes the
 * files.
 */
class ProductImageController extends AdminController
{
    /**
     * Most files taken from one upload (PHP's default max_file_uploads).
     */
    public const int MAX_FILES = 20;

    public function upload(int $productId): RedirectResponse|ResponseInterface
    {
        $this->findProduct($productId);

        if ($this->request->isAJAX()) {
            return $this->uploadOne($productId);
        }

        $files = [];

        foreach ($this->request->getFileMultiple('images') ?? [] as $file) {
            if ($file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                $files[] = $file;
            }
        }

        if ($files === []) {
            return $this->back($productId, null, [lang('Catalog.images.errors.missing')]);
        }

        if (count($files) > self::MAX_FILES) {
            return $this->back($productId, null, [lang('Catalog.images.errors.tooMany', [self::MAX_FILES])]);
        }

        $variantId = $this->postIntOrNull('variant_id');
        $alt       = $this->postString('alt');
        $service   = new ProductImageService();
        $uploaded  = 0;
        $errors    = [];

        foreach ($files as $file) {
            $name = mb_substr($file->getClientName(), 0, 100);

            if (! $file->isValid()) {
                $errors[] = lang('Catalog.images.errors.file', [$name, $file->getErrorString()]);

                continue;
            }

            try {
                $service->upload($productId, $file->getTempName(), $variantId, $alt);
                $uploaded++;
            } catch (CatalogValidationException $e) {
                $errors[] = lang('Catalog.images.errors.file', [$name, implode(' ', $e->getErrors())]);
            }
        }

        return $this->back($productId, $uploaded > 0 ? lang('Catalog.images.uploaded', [$uploaded]) : null, $errors);
    }

    /**
     * Saves the alt text, variant and position of every image at once.
     */
    public function update(int $productId): RedirectResponse
    {
        $this->findProduct($productId);

        /** @var array<int|string, mixed> $posted */
        $posted  = (array) $this->request->getPost('images');
        $changes = [];

        foreach ($posted as $imageId => $fields) {
            if (! is_numeric($imageId) || ! is_array($fields)) {
                continue;
            }

            $variant  = trim((string) ($fields['variant_id'] ?? ''));
            $position = trim((string) ($fields['position'] ?? ''));

            $changes[(int) $imageId] = [
                'alt' => is_scalar($fields['alt'] ?? null) ? (string) $fields['alt'] : null,
                // Missing from the form: '' keeps the stored kind
                'kind'       => is_string($fields['kind'] ?? null) ? $fields['kind'] : '',
                'variant_id' => ctype_digit($variant) && $variant !== '0' ? (int) $variant : null,
                'position'   => preg_match('/\A-?\d{1,6}\z/', $position) === 1 ? (int) $position : 0,
            ];
        }

        try {
            (new ProductImageService())->update($productId, $changes);
        } catch (CatalogValidationException $e) {
            return $this->back($productId, null, array_values($e->getErrors()));
        }

        return $this->back($productId, lang('Catalog.images.updated'));
    }

    public function delete(int $productId, int $imageId): RedirectResponse|string
    {
        $this->findProduct($productId);

        try {
            (new ProductImageService())->delete($productId, $imageId);
        } catch (CatalogValidationException $e) {
            return $this->wantsFragment() ? $this->answer($productId, 'danger', implode(' ', $e->getErrors())) : $this->back($productId, null, array_values($e->getErrors()));
        }

        // htmx swaps the card for this (nothing), plus the toast
        return $this->answer($productId, 'success', lang('Catalog.images.deleted'));
    }

    /**
     * Drag and drop: the dragged order of the images (ids, the first is the
     * main image).
     */
    public function order(int $productId): RedirectResponse|string
    {
        $this->findProduct($productId);

        $ids     = array_values(array_filter(explode(',', $this->postString('order')), ctype_digit(...)));
        $changes = [];

        foreach ($ids as $position => $id) {
            $changes[(int) $id] = ['position' => $position];
        }

        try {
            (new ProductImageService())->update($productId, $changes);
        } catch (CatalogValidationException $e) {
            return $this->answer($productId, 'danger', implode(' ', $e->getErrors()));
        }

        return $this->answer($productId, 'success', lang('Catalog.images.ordered'));
    }

    /**
     * One image's alt text and variant, saved as they change.
     */
    public function save(int $productId, int $imageId): RedirectResponse|string
    {
        $this->findProduct($productId);

        $variant = $this->postString('variant_id');

        try {
            (new ProductImageService())->update($productId, [$imageId => [
                'alt'        => $this->postString('alt'),
                'kind'       => $this->postString('kind'),
                'variant_id' => ctype_digit($variant) && $variant !== '0' ? (int) $variant : null,
            ]]);
        } catch (CatalogValidationException $e) {
            return $this->answer($productId, 'danger', implode(' ', $e->getErrors()));
        }

        return $this->answer($productId, 'success', lang('Catalog.images.saved'));
    }

    private function findProduct(int $productId): Product
    {
        $product = model(ProductModel::class, false)->withDeleted()->find($productId);

        if (! $product instanceof Product) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $product;
    }

    /**
     * @param list<string> $errors
     */
    private function back(int $productId, ?string $message, array $errors = []): RedirectResponse
    {
        // The page opens on its images tab again (a boosted redirect drops the #fragment)
        $redirect = redirect()->to(url_to('admin-catalog-product-edit', $productId) . '#images')->with('tab', 'images');

        if ($message !== null) {
            $redirect->with('message', $message);
        }

        if ($errors !== []) {
            $redirect->with('errors', $errors);
        }

        return $redirect;
    }

    /**
     * One file sent by the upload area (XMLHttpRequest, with progress): the
     * new image's card, or 422 with the reason. The regenerated CSRF token
     * comes back in X-CSRF-TOKEN for the next file.
     */
    private function uploadOne(int $productId): ResponseInterface
    {
        $this->response->setHeader('X-CSRF-TOKEN', csrf_hash());

        $file = $this->request->getFile('image');

        if ($file === null || ! $file->isValid()) {
            return $this->response->setStatusCode(422)->setBody(esc($file?->getErrorString() ?? lang('Catalog.images.errors.missing')));
        }

        try {
            $image = (new ProductImageService())->upload($productId, $file->getTempName());
        } catch (CatalogValidationException $e) {
            return $this->response->setStatusCode(422)->setBody(esc(implode(' ', $e->getErrors())));
        }

        return $this->response->setStatusCode(201)->setBody(view('IgniterShop\Catalog\Views\Admin\products\_image_card', [
            'product'        => $productId,
            'image'          => $this->imageRow($image),
            'variantChoices' => $this->variantChoices($productId),
        ]));
    }

    /**
     * A change made in place: a toast (and a fresh CSRF token) for htmx,
     * otherwise back to the images tab.
     */
    private function answer(int $productId, string $type, string $message): RedirectResponse|string
    {
        if (! $this->wantsFragment()) {
            return $type === 'success' ? $this->back($productId, $message) : $this->back($productId, null, [$message]);
        }

        return view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $type, 'message' => $message]);
    }
}
