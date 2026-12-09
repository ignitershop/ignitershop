<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Libraries\ProductDocuments;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Media\Entities\Media;
use IgniterShop\Media\Exceptions\MediaException;
use IgniterShop\Media\Services\MediaService;

/**
 * Documents of a product (manuals, data sheets, certificates), managed
 * from its edit page: upload, title, public or internal, order and
 * delete. The Media domain checks and stores the files.
 */
class ProductDocumentController extends AdminController
{
    /**
     * Most files taken from one plain form upload (PHP's max_file_uploads).
     */
    public const int MAX_FILES = 20;

    /**
     * A document as the admin shows it.
     *
     * @return array{id: int, title: string, name: string, mime: string, kind: string, size: int, isPublic: bool, previewUrl: string, downloadUrl: string, publicUrl: string}
     */
    public static function row(Media $media): array
    {
        return [
            'id'          => (int) $media->id,
            'title'       => (string) $media->title,
            'name'        => $media->original_name,
            'mime'        => $media->mime,
            'kind'        => $media->kind(),
            'size'        => $media->size,
            'isPublic'    => $media->is_public,
            'previewUrl'  => $media->adminUrl(),
            'downloadUrl' => $media->adminUrl(true),
            'publicUrl'   => $media->publicUrl(),
        ];
    }

    public function upload(int $productId): RedirectResponse|ResponseInterface
    {
        $this->findProduct($productId);

        if ($this->request->isAJAX()) {
            return $this->uploadOne($productId);
        }

        $files = [];

        foreach ($this->request->getFileMultiple('documents') ?? [] as $file) {
            if ($file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                $files[] = $file;
            }
        }

        if ($files === []) {
            return $this->back($productId, null, [lang('Catalog.documents.errors.missing')]);
        }

        if (count($files) > self::MAX_FILES) {
            return $this->back($productId, null, [lang('Catalog.documents.errors.tooMany', [self::MAX_FILES])]);
        }

        $service  = new MediaService();
        $public   = $this->postFlag('is_public') === 1;
        $uploaded = 0;
        $errors   = [];

        foreach ($files as $file) {
            try {
                $service->upload(ProductDocuments::SOURCE, $productId, $file, ['public' => $public]);
                $uploaded++;
            } catch (MediaException $e) {
                $errors[] = lang('Catalog.documents.errors.file', [mb_substr($file->getClientName(), 0, 100), implode(' ', $e->getErrors())]);
            }
        }

        return $this->back($productId, $uploaded > 0 ? lang('Catalog.documents.uploaded', [$uploaded]) : null, $errors);
    }

    /**
     * One document's title and visibility, saved as they change.
     */
    public function save(int $productId, int $mediaId): RedirectResponse|string
    {
        $this->findProduct($productId);
        $media = $this->findDocument($productId, $mediaId);

        try {
            (new MediaService())->update($media, [
                'title'  => $this->postString('title'),
                'public' => $this->postFlag('is_public') === 1,
            ]);
        } catch (MediaException $e) {
            return $this->answer($productId, 'danger', implode(' ', $e->getErrors()));
        }

        return $this->answer($productId, 'success', lang('Catalog.documents.saved'));
    }

    /**
     * Drag and drop: the dragged order of the documents (ids).
     */
    public function order(int $productId): RedirectResponse|string
    {
        $this->findProduct($productId);

        $ids = array_map(intval(...), array_values(array_filter(explode(',', $this->postString('order')), ctype_digit(...))));
        (new MediaService())->reorder(ProductDocuments::SOURCE, $productId, $ids);

        return $this->answer($productId, 'success', lang('Catalog.documents.ordered'));
    }

    public function delete(int $productId, int $mediaId): RedirectResponse|string
    {
        $this->findProduct($productId);
        (new MediaService())->delete($this->findDocument($productId, $mediaId));

        // htmx swaps the row for this (nothing), plus the toast
        return $this->answer($productId, 'success', lang('Catalog.documents.deleted'));
    }

    private function findProduct(int $productId): Product
    {
        $product = model(ProductModel::class, false)->withDeleted()->find($productId);

        if (! $product instanceof Product) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $product;
    }

    private function findDocument(int $productId, int $mediaId): Media
    {
        $media = (new MediaService())->findOf(ProductDocuments::SOURCE, $productId, $mediaId);

        if (! $media instanceof Media) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $media;
    }

    /**
     * One file sent by the upload area (XMLHttpRequest, with progress): the
     * new document's row, or 422 with the reason. The regenerated CSRF
     * token comes back in X-CSRF-TOKEN for the next file.
     */
    private function uploadOne(int $productId): ResponseInterface
    {
        $this->response->setHeader('X-CSRF-TOKEN', csrf_hash());

        $file = $this->request->getFile('document');

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return $this->response->setStatusCode(422)->setBody(esc(lang('Catalog.documents.errors.missing')));
        }

        try {
            $media = (new MediaService())->upload(ProductDocuments::SOURCE, $productId, $file, ['public' => $this->postFlag('is_public') === 1]);
        } catch (MediaException $e) {
            return $this->response->setStatusCode(422)->setBody(esc(implode(' ', $e->getErrors())));
        }

        helper('media');

        return $this->response->setStatusCode(201)->setBody(view('IgniterShop\Catalog\Views\Admin\products\_document_row', [
            'product'  => $productId,
            'document' => self::row($media),
        ]));
    }

    /**
     * @param list<string> $errors
     */
    private function back(int $productId, ?string $message, array $errors = []): RedirectResponse
    {
        // The page opens on its documents tab again (a boosted redirect drops the #fragment)
        $redirect = redirect()->to(url_to('admin-catalog-product-edit', $productId) . '#documents')->with('tab', 'documents');

        if ($message !== null) {
            $redirect->with('message', $message);
        }

        if ($errors !== []) {
            $redirect->with('errors', $errors);
        }

        return $redirect;
    }

    /**
     * A change made in place: a toast (and a fresh CSRF token) for htmx,
     * otherwise back to the documents tab.
     */
    private function answer(int $productId, string $type, string $message): RedirectResponse|string
    {
        if (! $this->wantsFragment()) {
            return $type === 'success' ? $this->back($productId, $message) : $this->back($productId, null, [$message]);
        }

        return view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $type, 'message' => $message]);
    }
}
