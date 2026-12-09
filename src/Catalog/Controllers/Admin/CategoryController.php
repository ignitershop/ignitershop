<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use IgniterShop\Catalog\Config\CategoryImages;
use IgniterShop\Catalog\Entities\Category;
use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Catalog\Models\CategoryModel;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Core\Services\RunsInTransaction;

/**
 * The category tree: a sortable tree (drag and drop, show/hide switch),
 * create, edit (including moving under another parent) and delete.
 */
class CategoryController extends AdminController
{
    use RunsInTransaction;

    /**
     * @var list<string>
     */
    public const array TRANSLATION_FIELDS = ['name', 'slug', 'description', 'meta_title', 'meta_description'];

    public function index(): string
    {
        $counts = $this->productCounts();
        $build  = function (array $nodes) use (&$build, $counts): array {
            $branch = [];

            foreach ($nodes as $node) {
                /** @var Category $category */
                $category = $node['category'];

                $branch[] = [
                    'id'           => (int) $category->id,
                    'name'         => $this->translated($category),
                    'slug'         => $this->translated($category, 'slug'),
                    'isActive'     => $category->is_active,
                    'productCount' => $counts[(int) $category->id] ?? 0,
                    'children'     => $build($node['children']),
                ];
            }

            return $branch;
        };

        $tree = $build(model(CategoryModel::class, false)->withAllTranslations()->tree(false));

        return view('IgniterShop\Catalog\Views\Admin\categories\index', ['tree' => $tree]);
    }

    /**
     * Drag and drop: puts a category under a parent (empty for the top
     * level) at a position among its children.
     */
    public function place(): RedirectResponse|ResponseInterface|string
    {
        $rules = [
            'category_id' => 'required|is_natural_no_zero|is_not_unique[categories.id]',
            'parent_id'   => 'permit_empty|is_natural_no_zero|is_not_unique[categories.id]',
            'position'    => 'required|is_natural',
        ];

        if (! $this->validateData($this->request->getPost(array_keys($rules)) ?? [], $rules)) {
            return $this->placeFailed(lang('Catalog.admin.categories.placeFailed'));
        }

        try {
            (new CategoryService())->place(
                (int) $this->postString('category_id'),
                $this->postIntOrNull('parent_id'),
                (int) $this->postString('position'),
            );
        } catch (CatalogValidationException $e) {
            return $this->placeFailed(implode(' ', $e->getErrors()));
        }

        return $this->changed(lang('Catalog.admin.categories.placed'));
    }

    /**
     * The switch in the tree: shows or hides a category in the shop.
     */
    public function active(int $categoryId): RedirectResponse|string
    {
        $this->findCategory($categoryId);

        $active = $this->postFlag('is_active');
        model(CategoryModel::class, false)->update($categoryId, ['is_active' => $active]);

        return $this->changed(lang($active === 1 ? 'Catalog.admin.categories.shown' : 'Catalog.admin.categories.hidden'));
    }

    public function new(): string
    {
        return $this->form(null, [
            'parent_id'    => (string) $this->request->getGet('parent_id'),
            'is_active'    => '1',
            'is_business'  => '0',
            'translations' => $this->translationValues(null, self::TRANSLATION_FIELDS),
        ]);
    }

    public function create(): RedirectResponse|string
    {
        if (! $this->validate($this->rules())) {
            return $this->form(null, $this->request->getPost(), $this->validator->getErrors());
        }

        $translations = $this->postedTranslations(self::TRANSLATION_FIELDS);
        $default      = $this->defaultLocale();

        try {
            $categoryId = $this->transaction(Database::connect(), function () use ($translations, $default): int {
                $service = new CategoryService();

                try {
                    $categoryId = $service->create(
                        [
                            'parent_id'   => $this->postIntOrNull('parent_id'),
                            'is_active'   => $this->postFlag('is_active'),
                            'is_business' => $this->postFlag('is_business'),
                        ],
                        [$default => $translations[$default] ?? []],
                    );
                } catch (CatalogValidationException $e) {
                    throw CatalogValidationException::withErrors($this->localeErrors($e->getErrors(), self::TRANSLATION_FIELDS));
                }

                $this->saveOtherLocales($translations, static function (string $locale, array $fields) use ($service, $categoryId): void {
                    $service->saveTranslation($categoryId, $locale, $fields);
                });

                // Dropped at a place in the form's tree, not at the end
                $position = $this->postIntOrNull('position');

                if ($position !== null) {
                    $service->place($categoryId, $this->postIntOrNull('parent_id'), $position);
                }

                return $categoryId;
            });
        } catch (CatalogValidationException $e) {
            return $this->form(null, $this->request->getPost(), $e->getErrors());
        }

        $imageError = $this->saveImage($categoryId);

        if ($imageError !== null) {
            return $this->failure('admin-catalog-category-edit', lang('Catalog.admin.categories.savedWithoutImage', [$imageError]), $categoryId);
        }

        return $this->success('admin-catalog-categories', lang('Catalog.admin.categories.created'));
    }

    public function edit(int $categoryId): string
    {
        $category = $this->findCategory($categoryId);

        return $this->form($category, [
            'parent_id'    => (string) ($category->parent_id ?? ''),
            'is_active'    => $category->is_active ? '1' : '0',
            'is_business'  => $category->is_business ? '1' : '0',
            'translations' => $this->translationValues($category, self::TRANSLATION_FIELDS),
        ]);
    }

    public function update(int $categoryId): RedirectResponse|string
    {
        $category = $this->findCategory($categoryId);

        if (! $this->validate($this->rules())) {
            return $this->form($category, $this->request->getPost(), $this->validator->getErrors());
        }

        try {
            $this->transaction(Database::connect(), function () use ($categoryId, $category): void {
                $service    = new CategoryService();
                $categories = model(CategoryModel::class, false);

                if (! $categories->update($categoryId, ['is_active' => $this->postFlag('is_active'), 'is_business' => $this->postFlag('is_business')])) {
                    throw CatalogValidationException::withErrors($categories->errors());
                }

                // Dragged in the form: parent and position. Without
                // JavaScript only the parent is chosen, and a new parent
                // takes it at the end.
                $parentId = $this->postIntOrNull('parent_id');
                $position = $this->postIntOrNull('position');

                if ($position !== null) {
                    $service->place($categoryId, $parentId, $position);
                } elseif ($parentId !== ($category->parent_id === null ? null : (int) $category->parent_id)) {
                    $service->place($categoryId, $parentId, PHP_INT_MAX);
                }

                $translations = $this->postedTranslations(self::TRANSLATION_FIELDS);

                foreach ($translations as $locale => $fields) {
                    try {
                        $service->saveTranslation($categoryId, $locale, $fields);
                    } catch (CatalogValidationException $e) {
                        throw CatalogValidationException::withErrors($this->prefixErrors($e->getErrors(), 'translations.' . $locale . '.'));
                    }
                }

                foreach ($this->removedLocales($translations) as $locale) {
                    $service->deleteTranslation($categoryId, $locale);
                }
            });
        } catch (CatalogValidationException $e) {
            return $this->form($category, $this->request->getPost(), $e->getErrors());
        }

        $imageError = $this->saveImage($categoryId);

        if ($imageError !== null) {
            return $this->failure('admin-catalog-category-edit', lang('Catalog.admin.categories.savedWithoutImage', [$imageError]), $categoryId);
        }

        return $this->success('admin-catalog-categories', lang('Catalog.admin.categories.updated'));
    }

    /**
     * Deletes a category without subcategories. Its products only lose the
     * link to it; the products themselves stay.
     */
    public function delete(int $categoryId): RedirectResponse
    {
        $this->findCategory($categoryId);

        try {
            (new CategoryService())->delete($categoryId);
        } catch (CatalogValidationException) {
            return $this->failure('admin-catalog-categories', lang('Catalog.admin.categories.hasChildren'));
        }

        return $this->success('admin-catalog-categories', lang('Catalog.admin.categories.deleted'));
    }

    /**
     * URL of the smallest rendition of the category's image, for the form.
     */
    private function imagePreview(Category $category): ?string
    {
        if (! $category->hasImage()) {
            return null;
        }

        $renditions = new ImageRenditions(config(CategoryImages::class));
        $widths     = $renditions->widths((int) $category->image_width);

        return $widths === [] ? null : $renditions->url((string) $category->image_path, $widths[0], ImageRenditions::JPEG);
    }

    /**
     * The recommended order of the products placed directly in a category,
     * changed by dragging (the storefront's default order of the category).
     */
    public function products(int $categoryId): string
    {
        $category = $this->findCategory($categoryId);
        $rows     = Database::connect()->table('product_categories pc')
            ->select('pc.product_id')
            ->join('products p', 'p.id = pc.product_id')
            ->where('pc.category_id', $categoryId)
            ->where('p.deleted_at')
            ->orderBy('pc.sort_order', 'ASC')
            ->orderBy('p.created_at', 'DESC')
            ->orderBy('p.id', 'DESC')
            ->get()
            ->getResultArray();

        $ids  = array_map(static fn (array $row): int => (int) $row['product_id'], $rows);
        $byId = [];
        /** @var list<Product> $products */
        $products = $ids === [] ? [] : model(ProductModel::class, false)->withAllTranslations()->whereIn('id', $ids)->findAll();

        foreach ($products as $product) {
            $byId[(int) $product->id] = $product;
        }

        $items = [];

        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $items[] = ['id' => $id, 'name' => $this->translated($byId[$id]), 'status' => $byId[$id]->getStatusEnum()->label(), 'isActive' => $byId[$id]->status === 'active'];
            }
        }

        return view('IgniterShop\Catalog\Views\Admin\categories\products', [
            'category' => $category,
            'name'     => $this->translated($category),
            'items'    => $items,
        ]);
    }

    /**
     * Saves the dragged order (htmx: a toast; otherwise back to the page).
     */
    public function orderProducts(int $categoryId): RedirectResponse|string
    {
        $this->findCategory($categoryId);

        $ids = array_values(array_map(intval(...), array_filter(
            explode(',', (string) $this->request->getPost('order')),
            ctype_digit(...),
        )));

        (new ProductService())->orderInCategory($categoryId, $ids);

        $message = lang('Catalog.admin.categories.productsOrdered');

        if (! $this->wantsFragment()) {
            return $this->success('admin-catalog-category-products', $message, $categoryId);
        }

        return view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'success', 'message' => $message]);
    }

    /**
     * The image part of the form, once the rest is saved: take the image
     * away, or put a new one in its place.
     *
     * @return string|null why the upload was refused
     */
    private function saveImage(int $categoryId): ?string
    {
        $service = new CategoryService();

        if ($this->postFlag('remove_image') === 1) {
            $service->removeImage($categoryId);
        }

        $file = $this->request->getFile('image');

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (! $file->isValid()) {
            return $file->getErrorString();
        }

        try {
            $service->setImage($categoryId, $file->getTempName());
        } catch (CatalogValidationException $e) {
            return implode(' ', $e->getErrors());
        }

        return null;
    }

    /**
     * A change made in place in the tree: a toast for htmx, otherwise back
     * to the list.
     */
    private function changed(string $message): RedirectResponse|string
    {
        if (! $this->wantsFragment()) {
            return $this->success('admin-catalog-categories', $message);
        }

        return view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'success', 'message' => $message]);
    }

    /**
     * The tree in the browser no longer matches the database: reload it,
     * with the reason as a toast.
     */
    private function placeFailed(string $message): RedirectResponse|ResponseInterface
    {
        if (! $this->wantsFragment()) {
            return $this->failure('admin-catalog-categories', $message);
        }

        session()->setFlashdata('error', $message);

        return $this->response->setHeader('HX-Refresh', 'true');
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    private function rules(): array
    {
        $file = $this->request->getFile('image');
        // A first check of an uploaded image; ImageProcessor reads the content itself
        $image = $file === null || $file->getError() === UPLOAD_ERR_NO_FILE ? [] : [
            'image' => ['label' => lang('Catalog.admin.categories.image'), 'rules' => 'is_image[image]|mime_in[image,image/jpeg,image/png,image/webp]|max_size[image,' . intdiv(config(CategoryImages::class)->maxBytes, 1024) . ']'],
        ];

        return [
            ...$image,
            'parent_id'   => ['label' => lang('Catalog.fields.parent'), 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[categories.id]'],
            'position'    => ['label' => lang('Catalog.fields.position'), 'rules' => 'permit_empty|is_natural'],
            'is_active'   => ['label' => lang('Catalog.admin.fields.is_active'), 'rules' => 'permit_empty|in_list[0,1]'],
            'is_business' => ['label' => lang('Catalog.admin.categories.isBusiness'), 'rules' => 'permit_empty|in_list[0,1]'],
            ...$this->translationRules([
                'name'             => 'max_length[191]',
                'slug'             => 'max_length[191]',
                'description'      => 'max_length[65535]',
                'meta_title'       => 'max_length[191]',
                'meta_description' => 'max_length[255]',
            ]),
        ];
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function form(?Category $category, array $form, array $errors = []): string
    {
        $categoryId = $category === null ? null : (int) $category->id;

        return view('IgniterShop\Catalog\Views\Admin\categories\form', [
            'category' => $category,
            'name'     => $category === null ? '' : $this->translated($category),
            'form'     => $form,
            'errors'   => $errors,
            'locales'  => $this->locales(),
            // A category cannot move under itself or anything below it.
            'parents'   => $this->categoryOptions($categoryId),
            'image'     => $category === null ? null : $this->imagePreview($category),
            'placement' => $this->placementTree(
                $categoryId,
                ($form['parent_id'] ?? '') === '' ? null : (int) $form['parent_id'],
                ($form['position'] ?? '') === '' ? null : (int) $form['position'],
            ),
            'action'    => $categoryId === null ? url_to('admin-catalog-category-create') : url_to('admin-catalog-category-update', $categoryId),
            'canDelete' => $categoryId !== null && model(CategoryModel::class, false)->where('parent_id', $categoryId)->countAllResults() === 0,
        ]);
    }

    /**
     * The tree for placing a category by dragging it in the form: every
     * other category, with the edited (or new) one as a marker where it
     * goes. Its own subcategories move with it, so they are left out, which
     * also keeps it from being dropped below itself.
     *
     * @param int|null $position null: where it is now, or the end for a new one
     *
     * @return list<array<string, mixed>> nodes {id, name, children} and one {current: true}
     */
    private function placementTree(?int $categoryId, ?int $parentId, ?int $position): array
    {
        $tree  = model(CategoryModel::class, false)->withAllTranslations()->tree(false);
        $build = function (array $nodes, ?int $levelParent) use (&$build, $categoryId, $parentId, $position): array {
            $branch = [];
            $index  = null;

            foreach ($nodes as $node) {
                /** @var Category $category */
                $category = $node['category'];
                $id       = (int) $category->id;

                if ($id === $categoryId) {
                    $index = count($branch);

                    continue;
                }

                $branch[] = ['id' => $id, 'name' => $this->translated($category), 'children' => $build($node['children'], $id)];
            }

            if ($levelParent === $parentId) {
                $at = $position ?? $index ?? count($branch);
                array_splice($branch, max(0, min($at, count($branch))), 0, [['current' => true]]);
            }

            return $branch;
        };

        return $build($tree, null);
    }

    /**
     * Number of (not archived) products in each category.
     *
     * @return array<int, int>
     */
    private function productCounts(): array
    {
        $rows = Database::connect()->table('product_categories')
            ->select('product_categories.category_id, COUNT(*) AS product_count')
            ->join('products', 'products.id = product_categories.product_id')
            ->where('products.deleted_at')
            ->groupBy('product_categories.category_id')
            ->get()
            ->getResultArray();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row['category_id']] = (int) $row['product_count'];
        }

        return $counts;
    }

    private function findCategory(int $categoryId): Category
    {
        $category = model(CategoryModel::class, false)->withAllTranslations()->find($categoryId);

        if (! $category instanceof Category) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $category;
    }
}
