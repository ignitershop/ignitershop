<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Database;
use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Config\Stock;
use IgniterShop\Catalog\Entities\PriceHistoryEntry;
use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Catalog\Libraries\PriceAdjustment;
use IgniterShop\Catalog\Libraries\ProductDocuments;
use IgniterShop\Catalog\Libraries\StockMovementRows;
use IgniterShop\Catalog\Models\CategoryModel;
use IgniterShop\Catalog\Models\PriceHistoryModel;
use IgniterShop\Catalog\Models\ProductImageModel;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Models\StockMovementModel;
use IgniterShop\Catalog\Services\PriceHistoryService;
use IgniterShop\Catalog\Services\ProductCsvExport;
use IgniterShop\Catalog\Services\ProductDuplicator;
use IgniterShop\Catalog\Services\ProductImageService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Catalog\Services\StockService;
use IgniterShop\Catalog\ViewModels\ProductPriceCard;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Media\Services\MediaService;
use IgniterShop\Tax\Database\Seeds\TaxClassSeeder;
use IgniterShop\Tax\Models\TaxClassModel;
use InvalidArgumentException;

/**
 * Products: the list, creating a product with its default variant, and
 * editing its status, VAT rate, translations and categories.
 */
class ProductController extends AdminController
{
    use RunsInTransaction;

    public const int PER_PAGE = 25;

    /**
     * Translated product fields edited in the admin.
     *
     * @var list<string>
     */
    public const array TRANSLATION_FIELDS = ['name', 'badge', 'slug', 'short_description', 'description', 'specs', 'safety_info', 'care_instructions', 'meta_title', 'meta_description'];

    public function index(): string
    {
        $data = $this->listing((array) $this->request->getGet());

        if ($this->wantsFragment()) {
            return view('IgniterShop\Catalog\Views\Admin\products\_table', $data);
        }

        return view('IgniterShop\Catalog\Views\Admin\products\index', $data);
    }

    /**
     * Bulk action of the product list: puts the checked products into a
     * category, or takes them out of it. Answers with the refreshed list
     * (the filters come along with the form) and a toast.
     */
    public function bulkCategories(): RedirectResponse|string
    {
        $productIds = $this->postedProductIds();
        $categoryId = (int) $this->request->getPost('bulk_category');
        $action     = (string) $this->request->getPost('bulk_action');

        $valid = $productIds !== []
            && in_array($action, ['add', 'remove'], true)
            && model(CategoryModel::class, false)->find($categoryId) !== null;

        if ($valid) {
            $service = new ProductService();

            if ($action === 'add') {
                $service->addToCategory($productIds, $categoryId);
            } else {
                $service->removeFromCategory($productIds, $categoryId);
            }
        }

        $message = $valid
            ? lang($action === 'add' ? 'Catalog.admin.products.bulkAdded' : 'Catalog.admin.products.bulkRemoved', [count($productIds)])
            : lang('Catalog.admin.products.bulkInvalid');

        return $this->bulkAnswer($valid, $message);
    }

    /**
     * Bulk action: sets the status of the checked products. Archived works
     * as the archive action (the product is soft-deleted too), and another
     * status brings an archived product back.
     */
    public function bulkStatus(): RedirectResponse|string
    {
        $productIds = $this->postedProductIds();
        $status     = ProductStatus::tryFrom($this->postString('bulk_status'));

        if ($productIds === [] || $status === null) {
            return $this->bulkAnswer(false, lang('Catalog.admin.productTools.bulkStatusInvalid'));
        }

        $changed = $this->transaction(Database::connect(), static function () use ($productIds, $status): int {
            $service = new ProductService();
            $changed = 0;

            foreach ($productIds as $productId) {
                try {
                    $changed += $service->setStatus($productId, $status) ? 1 : 0;
                } catch (CatalogValidationException) {
                    // An unknown product is counted as skipped
                }
            }

            return $changed;
        });

        return $this->bulkAnswer(true, lang('Catalog.admin.productTools.bulkStatusChanged', [$changed, count($productIds) - $changed]));
    }

    /**
     * Bulk action: raises or lowers the price of every variant of the
     * checked products by a percentage or an amount, rounded to cents and
     * never below 1 cent. Each change goes into the price history.
     */
    public function bulkPrice(): RedirectResponse|string
    {
        $productIds = $this->postedProductIds();
        $valid      = $productIds !== [] && $this->validateData([
            'price_direction' => $this->postString('price_direction'),
            'price_unit'      => $this->postString('price_unit'),
            'price_value'     => $this->postString('price_value'),
        ], [
            'price_direction' => 'required|in_list[increase,decrease]',
            'price_unit'      => 'required|in_list[' . PriceAdjustment::PERCENT . ',' . PriceAdjustment::AMOUNT . ']',
            'price_value'     => 'required|euros',
        ]);

        try {
            $adjustment = $valid ? PriceAdjustment::fromInput($this->postString('price_direction'), $this->postString('price_unit'), $this->postString('price_value')) : null;
        } catch (InvalidArgumentException) {
            $adjustment = null;
        }

        if ($adjustment === null) {
            return $this->bulkAnswer(false, lang('Catalog.admin.productTools.bulkPriceInvalid', [PriceAdjustment::MAX_PERCENT]));
        }

        $counts = (new ProductService())->adjustPrices($productIds, $adjustment);

        return $this->bulkAnswer(true, lang('Catalog.admin.productTools.bulkPriceChanged', [$counts['changed'], $counts['skipped']]));
    }

    /**
     * One row of the product list, for htmx: as it is, or with one of its
     * cells (price, stock or status) open for a quick edit (?edit=price).
     * Esc in the quick edit loads the row again.
     */
    public function row(int $productId): RedirectResponse|string
    {
        if (! $this->wantsFragment()) {
            return redirect()->to(url_to('admin-catalog-product-edit', $productId));
        }

        $row   = $this->listRow($productId);
        $field = $this->request->getGet('edit');
        $field = is_string($field) ? $field : '';

        return view('IgniterShop\Catalog\Views\Admin\products\_row', [
            'row'      => $row,
            'editing'  => in_array($field, $row['editable'], true) ? $field : '',
            'value'    => null,
            'error'    => '',
            'statuses' => $this->statusOptions(),
        ]);
    }

    /**
     * Saves a quick edit from the product list: the price or stock of a
     * product with a single variant, or the status of any product.
     * Answers with the row and a toast; when refused, the row stays open
     * with the error.
     */
    public function quickUpdate(int $productId): RedirectResponse|string
    {
        $this->findProduct($productId);

        $field = $this->postString('field');
        $value = $this->postString('value');
        $row   = $this->listRow($productId);
        $error = '';

        if (! in_array($field, $row['editable'], true)) {
            $error = lang('Catalog.admin.productTools.quickNotEditable');
        } elseif (! $this->validateData(['value' => $value], ['value' => [
            'label' => lang(match ($field) {
                'price' => 'Catalog.fields.price_gross',
                'stock' => 'Catalog.fields.stock_on_hand',
                default => 'Catalog.fields.status',
            }),
            'rules' => match ($field) {
                'price' => 'required|euros',
                'stock' => 'required|integer|greater_than_equal_to[-999999999]|less_than_equal_to[999999999]',
                default => 'required|in_list[' . ProductStatus::list() . ']',
            },
        ]])) {
            $error = (string) $this->validator->getError('value');
        } else {
            try {
                $this->saveQuickEdit($productId, $row, $field, $value);
            } catch (CatalogValidationException $e) {
                $error = implode(' ', $e->getErrors());
            }
        }

        $message = $error === '' ? lang('Catalog.admin.productTools.quickSaved') : $error;

        if (! $this->wantsFragment()) {
            return $error === '' ? $this->success('admin-catalog-products', $message) : $this->failure('admin-catalog-products', $message);
        }

        return view('IgniterShop\Catalog\Views\Admin\products\_row', [
            'row'      => $error === '' ? $this->listRow($productId) : $row,
            'editing'  => $error === '' ? '' : $field,
            'value'    => $value,
            'error'    => $error,
            'statuses' => $this->statusOptions(),
        ]) . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $error === '' ? 'success' : 'danger', 'message' => $message]);
    }

    /**
     * Saves the price and original price of a product with a single
     * variant from the price card of its Details tab, with the rules of the
     * variant form and through ProductService::changePrice(), so the price
     * history records it. Answers with the card and a toast, or goes back
     * to the product page without htmx.
     */
    public function price(int $productId): RedirectResponse|string
    {
        $this->findProduct($productId);

        $card    = ProductPriceCard::forProduct($productId);
        $variant = $card->single();
        $form    = ['price' => $this->postString('price'), 'compare_at_price' => $this->postString('compare_at_price')];
        $errors  = [];

        if (! $variant instanceof ProductVariant) {
            $errors = ['price' => lang('Catalog.admin.productTools.quickNotEditable')];
        } elseif (! $this->validateData($form, VariantController::priceRules())) {
            $errors = $this->validator->getErrors();
        } else {
            try {
                $this->savePrices((int) $variant->id, $form);
            } catch (CatalogValidationException $e) {
                $errors = $e->getErrors();
            }
        }

        $message = $errors === [] ? lang('Catalog.admin.products.priceSaved') : implode(' ', $errors);

        if (! $this->wantsFragment()) {
            return $errors === [] ? $this->success('admin-catalog-product-edit', $message, $productId) : $this->failure('admin-catalog-product-edit', $message, $productId);
        }

        if ($errors === []) {
            $card = ProductPriceCard::forProduct($productId);
            $form = $card->formValues();
        }

        return view('IgniterShop\Catalog\Views\Admin\products\_price_card', ['card' => $card, 'form' => $form, 'errors' => $errors])
            . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $errors === [] ? 'success' : 'danger', 'message' => $message]);
    }

    /**
     * Makes a draft copy of the product and opens it.
     */
    public function duplicate(int $productId): RedirectResponse
    {
        $this->findProduct($productId);

        try {
            $copyId = (new ProductDuplicator())->duplicate($productId);
        } catch (CatalogValidationException $e) {
            return $this->failure('admin-catalog-product-edit', implode(' ', $e->getErrors()), $productId);
        }

        return $this->success('admin-catalog-product-edit', lang('Catalog.admin.productTools.duplicated'), $copyId);
    }

    /**
     * The filtered product list (the same filters as the list, every page)
     * as a CSV file, one row per variant.
     */
    public function export(): DownloadResponse
    {
        $model = $this->filtered((array) $this->request->getGet())['model'];
        $ids   = array_map(intval(...), $model->orderBy('products.id', 'DESC')->findColumn('id') ?? []);

        /** @var DownloadResponse $download */
        $download = $this->response->download('products-' . date('Y-m-d') . '.csv', (new ProductCsvExport())->csv($ids));

        return $download->setContentType('text/csv');
    }

    public function new(): string
    {
        return $this->createForm([
            'status'       => ProductStatus::Draft->value,
            'tax_class_id' => (string) ($this->standardTaxClassId() ?? ''),
            'translations' => $this->translationValues(null, ['name']),
            'variant'      => ['sku' => '', 'price' => '', 'stock_on_hand' => '0'],
        ]);
    }

    public function create(): RedirectResponse|string
    {
        $rules = [
            'status'       => ['label' => lang('Catalog.fields.status'), 'rules' => 'required|in_list[' . ProductStatus::list() . ']'],
            'tax_class_id' => ['label' => lang('Catalog.fields.tax_class'), 'rules' => 'required|is_natural_no_zero|is_not_unique[tax_classes.id]'],
            // Empty: made from the name (ProductService::skuFor())
            'variant.sku'           => ['label' => lang('Catalog.fields.sku'), 'rules' => 'permit_empty|max_length[64]|regex_match[/^[A-Za-z0-9._-]+$/]|is_unique[product_variants.sku]'],
            'variant.price'         => ['label' => lang('Catalog.fields.price_gross'), 'rules' => 'required|euros'],
            'variant.stock_on_hand' => ['label' => lang('Catalog.fields.stock_on_hand'), 'rules' => 'permit_empty|integer'],
            ...$this->translationRules(['name' => 'max_length[191]']),
        ];

        if (! $this->validate($rules)) {
            return $this->createForm($this->request->getPost(), $this->validator->getErrors());
        }

        $translations = $this->postedTranslations(['name', 'slug']);
        $default      = $this->defaultLocale();

        try {
            $productId = $this->transaction(Database::connect(), function () use ($translations, $default): int {
                $service = new ProductService();

                try {
                    $productId = $service->create(
                        [
                            'tax_class_id' => (int) $this->postString('tax_class_id'),
                            'status'       => $this->postString('status'),
                        ],
                        [$default => $translations[$default] ?? []],
                        [
                            'sku'           => $this->postString('variant.sku') !== '' ? $this->postString('variant.sku') : $service->skuFor((string) ($translations[$default]['name'] ?? '')),
                            'price_gross'   => Money::toCents($this->postString('variant.price')),
                            'stock_on_hand' => (int) $this->postString('variant.stock_on_hand'),
                        ],
                        StockReason::Manual,
                        $this->currentUserId(),
                    );
                } catch (CatalogValidationException $e) {
                    throw CatalogValidationException::withErrors($this->variantErrors($this->localeErrors($e->getErrors(), ['name', 'slug'])));
                }

                $this->saveOtherLocales($translations, static function (string $locale, array $fields) use ($service, $productId): void {
                    $service->saveTranslation($productId, $locale, $fields);
                });

                return $productId;
            });
        } catch (CatalogValidationException $e) {
            return $this->createForm($this->request->getPost(), $e->getErrors());
        }

        return $this->success('admin-catalog-product-edit', lang('Catalog.admin.products.created'), $productId);
    }

    public function edit(int $productId): string
    {
        $product = $this->findProduct($productId);

        return $this->editForm($product, [
            'status'             => $product->status,
            'tax_class_id'       => (string) (model(TaxClassModel::class, false)->offeredId((int) $product->tax_class_id) ?? $product->tax_class_id),
            'is_made_to_measure' => $product->is_made_to_measure ? '1' : '0',
            'translations'       => $this->translationValues($product, self::TRANSLATION_FIELDS),
            'categories'         => array_map(strval(...), $this->categoryIdsOf($productId)),
            'primary_category'   => (string) ($this->categoryIdsOf($productId)[0] ?? ''),
        ] + service('productExtensions')->formValues($productId));
    }

    public function update(int $productId): RedirectResponse|string
    {
        $product = $this->findProduct($productId);

        $rules = [
            'status'             => ['label' => lang('Catalog.fields.status'), 'rules' => 'required|in_list[' . ProductStatus::list() . ']'],
            'tax_class_id'       => ['label' => lang('Catalog.fields.tax_class'), 'rules' => 'required|is_natural_no_zero|is_not_unique[tax_classes.id]'],
            'is_made_to_measure' => ['label' => lang('Catalog.fields.is_made_to_measure'), 'rules' => 'permit_empty|in_list[0,1]'],
            'categories.*'       => ['label' => lang('Catalog.admin.categories.title'), 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[categories.id]'],
            ...$this->translationRules([
                'name'              => 'max_length[191]',
                'badge'             => 'max_length[30]',
                'slug'              => 'max_length[191]',
                'short_description' => 'max_length[65535]',
                'description'       => 'max_length[16777215]',
                'safety_info'       => 'max_length[65535]',
                'care_instructions' => 'max_length[65535]',
                'specs'             => 'max_length[65535]',
                'meta_title'        => 'max_length[191]',
                'meta_description'  => 'max_length[255]',
            ]),
            // Fields of the product extensions (Config\Catalog::$productExtensions)
        ] + service('productExtensions')->rules();

        if (! $this->validate($rules)) {
            return $this->editForm($product, $this->request->getPost(), $this->validator->getErrors());
        }

        $categoryIds = array_values(array_map(intval(...), array_filter(
            (array) $this->request->getPost('categories'),
            is_numeric(...),
        )));
        // The main category goes first (product_categories.position 0); it
        // gives the product its breadcrumbs in the shop.
        $primary = $this->postIntOrNull('primary_category');

        if ($primary !== null && in_array($primary, $categoryIds, true)) {
            $categoryIds = [$primary, ...array_values(array_diff($categoryIds, [$primary]))];
        }

        try {
            $this->transaction(Database::connect(), function () use ($productId, $categoryIds): void {
                $products = model(ProductModel::class, false);

                if (! $products->update($productId, [
                    'status'             => $this->postString('status'),
                    'tax_class_id'       => (int) $this->request->getPost('tax_class_id'),
                    'is_made_to_measure' => $this->postFlag('is_made_to_measure'),
                ])) {
                    throw CatalogValidationException::withErrors($products->errors());
                }

                service('productExtensions')->save($productId, (array) $this->request->getPost());

                $translations = $this->postedTranslations(self::TRANSLATION_FIELDS);

                foreach ($translations as $locale => $fields) {
                    try {
                        (new ProductService())->saveTranslation($productId, $locale, $fields);
                    } catch (CatalogValidationException $e) {
                        throw CatalogValidationException::withErrors($this->prefixErrors($e->getErrors(), 'translations.' . $locale . '.'));
                    }
                }

                foreach ($this->removedLocales($translations) as $locale) {
                    (new ProductService())->deleteTranslation($productId, $locale);
                }

                (new ProductService())->setCategories($productId, $categoryIds);
            });
        } catch (CatalogValidationException $e) {
            return $this->editForm($product, $this->request->getPost(), $e->getErrors());
        }

        return $this->success('admin-catalog-product-edit', lang('Catalog.admin.products.updated'), $productId);
    }

    /**
     * Archives a product: its status becomes archived and it is soft-deleted,
     * so it leaves the shop and the default list but its orders keep it.
     */
    public function archive(int $productId): RedirectResponse
    {
        $this->findProduct($productId);

        (new ProductService())->setStatus($productId, ProductStatus::Archived);

        return $this->success('admin-catalog-products', lang('Catalog.admin.products.archived'));
    }

    /**
     * Brings an archived product back as a draft.
     */
    public function restore(int $productId): RedirectResponse
    {
        $this->findProduct($productId);

        $products = model(ProductModel::class, false);
        $products->builder()->where('id', $productId)->update(['deleted_at' => null]);
        $products->update($productId, ['status' => ProductStatus::Draft->value]);

        return $this->success('admin-catalog-product-edit', lang('Catalog.admin.products.restored'), $productId);
    }

    /**
     * One page of the product list for the given filters (q, status,
     * missing, category, page).
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function listing(array $params): array
    {
        $filters = $this->filtered($params);
        $model   = $filters['model'];

        /** @var list<Product> $products */
        $products = $model->withAllTranslations()
            ->orderBy('products.id', 'DESC')
            ->paginate(self::PER_PAGE, 'default', $filters['page']);

        return [
            'search'     => $filters['search'],
            'status'     => $filters['status'],
            'missing'    => $filters['missing'],
            'category'   => $filters['category'],
            'rows'       => $this->listRows($products),
            'statuses'   => $this->statusOptions(),
            'languages'  => array_slice($this->locales(), 1),
            'categories' => $this->categoryOptions(),
            'page'       => $model->pager->getCurrentPage(),
            'pageCount'  => $model->pager->getPageCount(),
            'total'      => $model->pager->getTotal(),
        ];
    }

    /**
     * The product model with the list filters applied (q, status, missing,
     * category), and the filters as understood.
     *
     * @param array<string, mixed> $params
     *
     * @return array{model: ProductModel, search: string, status: string, missing: string, category: int, page: int}
     */
    private function filtered(array $params): array
    {
        $text   = static fn (string $key): string => is_string($params[$key] ?? null) ? $params[$key] : '';
        $search = trim($text('q'));
        $status = $text('status');
        $page   = max(1, (int) $text('page'));
        // Products without a translation in an enabled language (Settings › Languages)
        $missing = $text('missing');
        $missing = in_array($missing, array_slice($this->locales(), 1), true) ? $missing : '';

        // Products in a category or anywhere below it
        $category    = (int) $text('category');
        $categoryIds = $category > 0 && model(CategoryModel::class, false)->find($category) !== null
            ? [$category, ...model(CategoryModel::class, false)->descendantIds($category)]
            : [];
        $category = $categoryIds === [] ? 0 : $category;

        if (ProductStatus::tryFrom($status) === null) {
            $status = '';
        }

        $model = model(ProductModel::class, false);

        if ($status === ProductStatus::Archived->value) {
            // Archived products are soft-deleted as well.
            $model->withDeleted()->where('products.status', $status);
        } elseif ($status !== '') {
            $model->where('products.status', $status);
        }

        if ($categoryIds !== []) {
            $model->whereIn('products.id', static fn (BaseBuilder $builder): BaseBuilder => $builder
                ->select('product_id')
                ->from('product_categories')
                ->whereIn('category_id', $categoryIds));
        }

        if ($missing !== '') {
            $model->whereNotIn('products.id', static fn (BaseBuilder $builder): BaseBuilder => $builder
                ->select('product_id')
                ->from('product_translations')
                ->where('locale', $missing));
        }

        if ($search !== '') {
            $model->groupStart()
                ->whereIn('products.id', static fn (BaseBuilder $builder): BaseBuilder => $builder
                    ->select('product_id')
                    ->from('product_translations')
                    ->like('name', $search))
                ->orWhereIn('products.id', static fn (BaseBuilder $builder): BaseBuilder => $builder
                    ->select('product_id')
                    ->from('product_variants')
                    ->where('deleted_at')
                    ->like('sku', $search))
                ->groupEnd();
        }

        return [
            'model'    => $model,
            'search'   => $search,
            'status'   => $status,
            'missing'  => $missing,
            'category' => $category,
            'page'     => $page,
        ];
    }

    /**
     * Product ids checked in the list for a bulk action.
     *
     * @return list<int>
     */
    private function postedProductIds(): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter(
            (array) $this->request->getPost('product_ids'),
            static fn ($id): bool => is_string($id) && ctype_digit($id),
        ))));
    }

    /**
     * The answer to a bulk action: the refreshed list (the filters come
     * along with the form) and a toast, or a redirect without htmx.
     */
    private function bulkAnswer(bool $valid, string $message): RedirectResponse|string
    {
        if (! $this->wantsFragment()) {
            return $valid ? $this->success('admin-catalog-products', $message) : $this->failure('admin-catalog-products', $message);
        }

        return view('IgniterShop\Catalog\Views\Admin\products\_table', $this->listing((array) $this->request->getPost()))
            . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $valid ? 'success' : 'danger', 'message' => $message]);
    }

    /**
     * One product as a row of the list, archived ones included.
     *
     * @return array<string, mixed>
     */
    private function listRow(int $productId): array
    {
        return $this->listRows([$this->findProduct($productId)])[0];
    }

    /**
     * Saves a validated quick edit.
     *
     * @param array<string, mixed> $row
     *
     * @throws CatalogValidationException
     */
    private function saveQuickEdit(int $productId, array $row, string $field, string $value): void
    {
        $service   = new ProductService();
        $variantId = (int) $row['variantId'];

        if ($field === 'price') {
            $service->changePrice($variantId, Money::toCents($value));
        } elseif ($field === 'stock') {
            (new StockService())->set($variantId, (int) $value, StockReason::QuickEdit, null, null, $this->currentUserId());
        } else {
            $service->setStatus($productId, ProductStatus::from($value));
        }
    }

    /**
     * Saves validated prices of a variant: the original price on the
     * variant, the price through changePrice() for the price history.
     *
     * @param array{price: string, compare_at_price: string} $form
     *
     * @throws CatalogValidationException
     */
    private function savePrices(int $variantId, array $form): void
    {
        $this->transaction(Database::connect(), static function () use ($variantId, $form): void {
            $variants = model(ProductVariantModel::class, false);

            if (! $variants->update($variantId, ['compare_at_price_gross' => Money::toCentsOrNull($form['compare_at_price'])])) {
                $errors = $variants->errors();

                throw CatalogValidationException::withErrors(isset($errors['compare_at_price_gross']) ? ['compare_at_price' => $errors['compare_at_price_gross']] : $errors);
            }

            try {
                (new ProductService())->changePrice($variantId, Money::toCents($form['price']));
            } catch (CatalogValidationException $e) {
                throw CatalogValidationException::withErrors(['price' => implode(' ', $e->getErrors())]);
            }
        });
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function createForm(array $form, array $errors = []): string
    {
        return view('IgniterShop\Catalog\Views\Admin\products\new', [
            'form'       => $form,
            'errors'     => $errors,
            'locales'    => $this->locales(),
            'statuses'   => $this->statusOptions(),
            'taxClasses' => $this->taxClassOptions(),
        ]);
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function editForm(Product $product, array $form, array $errors = []): string
    {
        $productId = (int) $product->id;
        $variants  = $this->variantRows($productId);
        $media     = new MediaService();
        helper('media');

        $extensions = service('productExtensions');

        return view('IgniterShop\Catalog\Views\Admin\products\edit', [
            'product'    => $product,
            'name'       => $this->translated($product),
            'isArchived' => $product->deleted_at !== null,
            'form'       => $form,
            'errors'     => $errors,
            'locales'    => $this->locales(),
            'statuses'   => $this->statusOptions(),
            'taxClasses' => $this->taxClassOptions(),
            // The tree for the picker: depth for the indent, the path to search in
            'categories' => array_map(static fn (array $row): array => [
                'id'    => (int) $row['category']->id,
                'name'  => $row['name'],
                'depth' => min($row['depth'], 5),
                'path'  => implode(' › ', $row['path']),
            ], $this->flatCategories()),
            'variants'     => $variants,
            'priceCard'    => ProductPriceCard::forProduct($productId),
            'priceHistory' => $this->priceHistoryRows($productId),
            'stockMoves'   => StockMovementRows::from(model(StockMovementModel::class, false)->latestForProduct($productId, config(Stock::class)->productSummaryLimit)),
            'images'       => $this->imageRows($productId),
            // Errors of the main form open its tab; otherwise the one the last action came from
            'activeTab'   => $errors !== [] ? 'details' : (is_string(session('tab')) ? session('tab') : ''),
            'imageLimits' => $this->imageLimits(),
            // Variants an image can show, labelled by SKU and options.
            'variantChoices' => $this->variantChoices($productId),
            // Manuals, data sheets, certificates (stored by IgniterShop\Media)
            'documents'      => array_map(ProductDocumentController::row(...), $media->listOf(ProductDocuments::SOURCE, $productId)),
            'documentLimits' => $media->limits(),
            'documentAccept' => $media->types()->acceptAttribute(),
            // Fields the product extensions add to the "Advanced" block, opened when one of them is invalid
            'extensionFields'  => $extensions->formFields($form, $errors),
            'advancedHasError' => isset($errors['tax_class_id']) || $extensions->hasErrors($errors),
        ]);
    }

    private function currentUserId(): ?int
    {
        $userId = auth()->id();

        return $userId === null ? null : (int) $userId;
    }

    /**
     * @return list<array{id: int, url: string, large: string, width: int, height: int, alt: string, kind: string, variantId: string, position: int}>
     */
    private function imageRows(int $productId): array
    {
        return array_map($this->imageRow(...), model(ProductImageModel::class, false)->ofProducts([$productId]));
    }

    /**
     * What the upload form tells the admin about accepted files.
     */
    private function imageLimits(): string
    {
        $config = config(ProductImages::class);

        return lang('Catalog.images.limits', [
            ProductImageService::supportsWebp() ? 'JPEG, PNG, WebP' : 'JPEG, PNG',
            (int) ($config->maxBytes / 1024 / 1024),
            $config->maxSide,
        ]);
    }

    /**
     * The smallest rendition of each product's first image, for the list.
     *
     * @param list<int> $productIds
     *
     * @return array<int, array{url: string, width: int, height: int}>
     */
    private function thumbnails(array $productIds): array
    {
        $renditions = new ImageRenditions();
        $thumbnails = [];

        foreach (model(ProductImageModel::class, false)->ofProducts($productIds) as $image) {
            $width = $renditions->widths($image->width)[0] ?? 0;

            if (isset($thumbnails[$image->product_id]) || $width === 0) {
                continue;
            }

            $thumbnails[$image->product_id] = [
                'url'    => $renditions->url($image->path, $width, ImageRenditions::JPEG),
                'width'  => $width,
                'height' => ImageRenditions::heightFor($width, $image->width, $image->height),
            ];
        }

        return $thumbnails;
    }

    private function findProduct(int $productId): Product
    {
        $product = model(ProductModel::class, false)->withDeleted()->withAllTranslations()->find($productId);

        if (! $product instanceof Product) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $product;
    }

    /**
     * @param list<Product> $products
     *
     * @return list<array<string, mixed>>
     */
    private function listRows(array $products): array
    {
        $ids      = array_map(static fn (Product $product): int => (int) $product->id, $products);
        $variants = [];

        if ($ids !== []) {
            /** @var list<ProductVariant> $found */
            $found = model(ProductVariantModel::class, false)
                ->whereIn('product_id', $ids)
                ->orderBy('is_default', 'DESC')
                ->orderBy('position', 'ASC')
                ->orderBy('id', 'ASC')
                ->findAll();

            foreach ($found as $variant) {
                $variants[$variant->product_id][] = $variant;
            }
        }

        $thumbnails = $this->thumbnails($ids);
        $rows       = [];

        foreach ($products as $product) {
            $productVariants = $variants[(int) $product->id] ?? [];
            $default         = $productVariants[0] ?? null;
            $single          = count($productVariants) === 1 ? $default : null;

            $rows[] = [
                'id'           => (int) $product->id,
                'name'         => $this->translated($product),
                'status'       => $product->getStatusEnum()->label(),
                'statusValue'  => $product->status,
                'statusBadge'  => $product->getStatusEnum()->badge(),
                'sku'          => $default->sku ?? '',
                'price'        => $this->formatPrice($default?->price_gross),
                'variantCount' => count($productVariants),
                'stock'        => array_sum(array_map(static fn (ProductVariant $variant): int => $variant->stock_on_hand, $productVariants)),
                'thumbnail'    => $thumbnails[(int) $product->id] ?? null,
                // Quick edit: the price and stock of a single variant, the status of any product
                'variantId'  => $single?->id,
                'priceEuros' => $single === null ? '' : Money::toEuros($single->price_gross),
                'editable'   => array_values(array_filter([$single !== null ? 'price' : null, $single?->track_stock === true ? 'stock' : null, 'status'])),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function variantRows(int $productId): array
    {
        /** @var list<ProductVariant> $variants */
        $variants = model(ProductVariantModel::class, false)
            ->where('product_id', $productId)
            ->orderBy('is_default', 'DESC')
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $variantIds = array_map(static fn (ProductVariant $variant): int => (int) $variant->id, $variants);
        $lowest     = (new PriceHistoryService())->lowestPricesBeforeCurrent($variantIds);
        $labels     = $this->variantOptionLabels($variantIds);
        $rows       = [];

        foreach ($variants as $variant) {
            $rows[] = [
                'id'             => (int) $variant->id,
                'sku'            => $variant->sku,
                'options'        => $labels[(int) $variant->id] ?? '',
                'isDefault'      => $variant->is_default,
                'price'          => $this->formatPrice($variant->price_gross),
                'compareAtPrice' => $this->formatPrice($variant->compare_at_price_gross),
                'lowestPrice'    => $this->formatPrice($lowest[(int) $variant->id] ?? null),
                'stock'          => $variant->stock_on_hand,
                'trackStock'     => $variant->track_stock,
                'madeToOrder'    => $variant->isMadeToOrder(),
            ];
        }

        return $rows;
    }

    /**
     * The latest price changes of all the product's variants.
     *
     * @return list<array{sku: string, price: string, validFrom: string}>
     */
    private function priceHistoryRows(int $productId, int $limit = 50): array
    {
        /** @var list<PriceHistoryEntry> $entries */
        $entries = model(PriceHistoryModel::class, false)
            ->select('price_history.*, product_variants.sku')
            ->join('product_variants', 'product_variants.id = price_history.variant_id')
            ->where('product_variants.product_id', $productId)
            ->orderBy('price_history.valid_from', 'DESC')
            ->orderBy('price_history.id', 'DESC')
            ->findAll($limit);

        return array_map(fn (PriceHistoryEntry $entry): array => [
            'sku'       => (string) $entry->sku,
            'price'     => $this->formatPrice($entry->price_gross),
            'validFrom' => $entry->valid_from->toDateTimeString(),
        ], $entries);
    }

    /**
     * @return list<int>
     */
    private function categoryIdsOf(int $productId): array
    {
        $rows = Database::connect()->table('product_categories')
            ->select('category_id')
            ->where('product_id', $productId)
            ->orderBy('position', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): int => (int) $row['category_id'], $rows);
    }

    /**
     * Errors from the default variant, keyed like the variant form fields.
     *
     * @param array<string, string> $errors
     *
     * @return array<string, string>
     */
    private function variantErrors(array $errors): array
    {
        $mapped = [];

        foreach ($errors as $field => $message) {
            $key = match ($field) {
                'sku'           => 'variant.sku',
                'price_gross'   => 'variant.price',
                'stock_on_hand' => 'variant.stock_on_hand',
                default         => $field,
            };
            $mapped[$key] = $message;
        }

        return $mapped;
    }

    /**
     * @return array<string, string>
     */
    private function statusOptions(): array
    {
        $options = [];

        foreach (ProductStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    /**
     * One option per tax class, with the rate in force today.
     *
     * @return array<int, string>
     */
    private function taxClassOptions(): array
    {
        $options = [];

        foreach (model(TaxClassModel::class, false)->offered() as $class) {
            $options[(int) $class->id] = lang('Catalog.admin.products.taxClassOption', [$class->getLabel(), $class->rateLabel()]);
        }

        return $options;
    }

    private function standardTaxClassId(): ?int
    {
        foreach (model(TaxClassModel::class, false)->offered() as $class) {
            if ($class->code === TaxClassSeeder::STANDARD) {
                return (int) $class->id;
            }
        }

        return null;
    }
}
