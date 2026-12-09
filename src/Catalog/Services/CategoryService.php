<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Config\CategoryImages;
use IgniterShop\Catalog\Entities\Category;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\ImageProcessor;
use IgniterShop\Catalog\Models\CategoryModel;
use IgniterShop\Catalog\Models\CategoryTranslationModel;
use IgniterShop\Core\Services\RunsInTransaction;

/**
 * Writes to the category tree: a category with its translations, and
 * moving a category under another without creating a cycle.
 *
 * @internal
 */
final readonly class CategoryService
{
    use RunsInTransaction;

    private CategoryModel $categories;
    private CategoryTranslationModel $translations;
    private TranslationWriter $writer;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(
        ?CategoryModel $categories = null,
        ?CategoryTranslationModel $translations = null,
        ?TranslationWriter $writer = null,
    ) {
        $this->categories   = $categories ?? model(CategoryModel::class, false);
        $this->translations = $translations ?? model(CategoryTranslationModel::class, false);
        $this->writer       = $writer ?? new TranslationWriter();
        $this->db           = Database::connect();
    }

    /**
     * @param array{parent_id?: int|null, position?: int, is_active?: bool|int, is_business?: bool|int} $category
     * @param array<string, array<string, mixed>>                                                       $translations locale => name, slug, …
     *
     * @return int the category id
     *
     * @throws CatalogValidationException
     */
    public function create(array $category, array $translations): int
    {
        $defaultLocale = config('App')->defaultLocale;

        if (! isset($translations[$defaultLocale])) {
            throw CatalogValidationException::withErrors([
                'translations' => lang('Catalog.validation.defaultLocaleRequired', [$defaultLocale]),
            ]);
        }

        return $this->transaction($this->db, function () use ($category, $translations): int {
            $parentId   = $category['parent_id'] ?? null;
            $categoryId = $this->categories->insert([
                'parent_id' => $parentId,
                // Without a position it goes to the end of its level
                'position'    => $category['position'] ?? $this->nextPosition($parentId),
                'is_active'   => (int) ($category['is_active'] ?? 1),
                'is_business' => (int) ($category['is_business'] ?? 0),
            ]);

            if ($categoryId === false) {
                throw CatalogValidationException::withErrors($this->categories->errors());
            }

            $categoryId = (int) $categoryId;

            foreach ($translations as $locale => $fields) {
                $this->writer->save($this->translations, 'category_id', $categoryId, (string) $locale, $fields);
            }

            return $categoryId;
        });
    }

    /**
     * Removes one (non-default) locale of a category.
     *
     * @throws CatalogValidationException for the default locale
     */
    public function deleteTranslation(int $categoryId, string $locale): void
    {
        $this->transaction($this->db, function () use ($categoryId, $locale): void {
            $this->writer->delete($this->translations, 'category_id', $categoryId, $locale);
        });
    }

    /**
     * Adds or updates one locale of a category.
     *
     * @param array<string, mixed> $fields name, slug, description, …
     *
     * @throws CatalogValidationException
     */
    public function saveTranslation(int $categoryId, string $locale, array $fields): void
    {
        $this->transaction($this->db, function () use ($categoryId, $locale, $fields): void {
            $this->writer->save($this->translations, 'category_id', $categoryId, $locale, $fields);
        });
    }

    /**
     * Moves a category under another one (or to the top with null).
     *
     * @throws CatalogValidationException when the new parent is the category itself or below it
     */
    public function move(int $categoryId, ?int $parentId, ?int $position = null): void
    {
        if ($parentId !== null
            && ($parentId === $categoryId || in_array($parentId, $this->categories->descendantIds($categoryId), true))) {
            throw CatalogValidationException::withErrors(['parent_id' => lang('Catalog.validation.categoryCycle')]);
        }

        $data = ['parent_id' => $parentId];

        if ($position !== null) {
            $data['position'] = $position;
        }

        if ($this->categories->update($categoryId, $data) === false) {
            throw CatalogValidationException::withErrors($this->categories->errors());
        }
    }

    /**
     * Puts a category at a place in the tree, as a drag and drop leaves it:
     * under $parentId (null for the top level) as its $index-th child. The
     * children of that parent are numbered 0, 1, 2, … afterwards.
     *
     * @throws CatalogValidationException when the new parent is the category itself or below it
     */
    public function place(int $categoryId, ?int $parentId, int $index): void
    {
        if ($parentId !== null
            && ($parentId === $categoryId || in_array($parentId, $this->categories->descendantIds($categoryId), true))) {
            throw CatalogValidationException::withErrors(['parent_id' => lang('Catalog.validation.categoryCycle')]);
        }

        $this->transaction($this->db, function () use ($categoryId, $parentId, $index): void {
            $siblings = $this->db->table('categories')
                ->select('id, position')
                ->where('parent_id', $parentId)
                ->where('id !=', $categoryId)
                ->orderBy('position', 'ASC')
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            $order = array_map(static fn (array $row): int => (int) $row['id'], $siblings);
            array_splice($order, max(0, min($index, count($order))), 0, [$categoryId]);

            $current = array_column($siblings, 'position', 'id');

            foreach ($order as $position => $id) {
                $data = $id === $categoryId ? ['parent_id' => $parentId, 'position' => $position] : ['position' => $position];

                // Only rows whose place changes, so their change events stay meaningful
                if ($id !== $categoryId && (int) $current[$id] === $position) {
                    continue;
                }

                if ($this->categories->update($id, $data) === false) {
                    throw CatalogValidationException::withErrors($this->categories->errors());
                }
            }
        });
    }

    /**
     * Sets the category's image from an upload, replacing the one it had.
     * The old files are removed once the new image is saved.
     *
     * @param string $file a readable file, e.g. UploadedFile::getTempName() after isValid()
     *
     * @throws CatalogValidationException
     */
    public function setImage(int $categoryId, string $file): void
    {
        $category = $this->categories->find($categoryId);

        if (! $category instanceof Category) {
            throw CatalogValidationException::withErrors(['image' => lang('Catalog.validation.categoryMissing')]);
        }

        $processor = new ImageProcessor(config(CategoryImages::class));

        try {
            $stored = $processor->store($file);
        } catch (CatalogValidationException $e) {
            throw CatalogValidationException::withErrors(['image' => implode(' ', $e->getErrors())]);
        }

        $saved = $this->categories->update($categoryId, [
            'image_path'     => $stored['path'],
            'image_width'    => $stored['width'],
            'image_height'   => $stored['height'],
            'image_has_webp' => $stored['hasWebp'] ? 1 : 0,
        ]);

        if ($saved === false) {
            ImageProcessor::unlinkAll($stored['files']);

            throw CatalogValidationException::withErrors($this->categories->errors());
        }

        $this->deleteFiles($category);
    }

    /**
     * Removes the category's image and its files.
     */
    public function removeImage(int $categoryId): void
    {
        $category = $this->categories->find($categoryId);

        if (! $category instanceof Category || ! $category->hasImage()) {
            return;
        }

        $this->categories->update($categoryId, ['image_path' => null, 'image_width' => null, 'image_height' => null, 'image_has_webp' => 0]);
        $this->deleteFiles($category);
    }

    /**
     * Deletes a category without subcategories, and its image files. Its
     * products only lose the link to it.
     *
     * @throws CatalogValidationException when it still has subcategories
     */
    public function delete(int $categoryId): void
    {
        if ($this->categories->where('parent_id', $categoryId)->countAllResults() > 0) {
            throw CatalogValidationException::withErrors(['category' => lang('Catalog.admin.categories.hasChildren')]);
        }

        $category = $this->categories->find($categoryId);
        $this->categories->delete($categoryId);

        if ($category instanceof Category) {
            $this->deleteFiles($category);
        }
    }

    private function deleteFiles(Category $category): void
    {
        if ($category->hasImage()) {
            ImageProcessor::unlinkAll((new ImageProcessor(config(CategoryImages::class)))->filesOf((string) $category->image_path, (int) $category->image_width));
        }
    }

    private function nextPosition(?int $parentId): int
    {
        $row = $this->db->table('categories')
            ->selectMax('position', 'last')
            ->where('parent_id', $parentId)
            ->get()
            ->getRowArray();

        return $row === null || $row['last'] === null ? 0 : (int) $row['last'] + 1;
    }
}
