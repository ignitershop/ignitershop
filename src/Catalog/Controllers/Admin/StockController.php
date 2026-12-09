<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Catalog\Config\Stock;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Libraries\StockMovementRows;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Models\StockMovementModel;
use IgniterShop\Catalog\Services\StockService;
use IgniterShop\Catalog\ViewModels\ProductPriceCard;

/**
 * The stock page (variants that track stock, with filters and an inline
 * change) and the stock change form of a variant's page. Every change goes
 * through StockService, so it is a recorded movement.
 */
class StockController extends AdminController
{
    public const array FILTERS = ['all', 'low', 'out'];
    public const array MODES   = ['add', 'remove', 'set'];

    public function index(): string
    {
        $data = $this->listing((array) $this->request->getGet());

        if ($this->wantsFragment()) {
            return view('IgniterShop\Catalog\Views\Admin\stock\_table', $data);
        }

        return view('IgniterShop\Catalog\Views\Admin\stock\index', $data);
    }

    /**
     * Adds, removes or sets the stock of a variant. `context` says which
     * partial an htmx request gets back: the row of the stock page (`list`),
     * the price card of the product page (`product`) or the movements card
     * of the variant's page (`variant`).
     */
    public function adjust(int $variantId): RedirectResponse|ResponseInterface|string
    {
        $variant = $this->findVariant($variantId);
        $context = in_array($this->postString('context'), ['list', 'product'], true) ? $this->postString('context') : 'variant';

        $valid = $this->validate([
            'mode'     => ['label' => lang('Catalog.stock.mode'), 'rules' => 'required|in_list[' . implode(',', self::MODES) . ']'],
            'quantity' => ['label' => lang('Catalog.stock.quantity'), 'rules' => 'required|is_natural|less_than_equal_to[999999]'],
            'reason'   => ['label' => lang('Catalog.stock.reason'), 'rules' => 'permit_empty|in_list[' . implode(',', array_map(static fn (StockReason $reason): string => $reason->value, StockReason::manualChoices())) . ']'],
            'note'     => ['label' => lang('Catalog.stock.note'), 'rules' => 'permit_empty|max_length[255]'],
        ]);

        if (! $variant->track_stock) {
            return $this->answer($variant, $context, false, lang('Catalog.stock.notTracked'));
        }

        if (! $valid) {
            return $this->answer($variant, $context, false, implode(' ', $this->validator->getErrors()));
        }

        $mode     = $this->postString('mode');
        $quantity = (int) $this->postString('quantity');
        $reason   = StockReason::tryFrom($this->postString('reason')) ?? StockReason::Manual;
        $note     = $this->postString('note');
        $userId   = auth()->id();
        $userId   = $userId === null ? null : (int) $userId;
        $service  = new StockService();
        $before   = $variant->stock_on_hand;

        $after = $mode === 'set'
            ? $service->set($variantId, $quantity, $reason, null, $note, $userId)
            : $service->adjust($variantId, $mode === 'add' ? $quantity : -$quantity, $reason, null, $note, $userId);

        $variant = $this->findVariant($variantId);

        return $this->answer($variant, $context, true, $after === $before ? lang('Catalog.stock.unchanged') : lang('Catalog.stock.adjusted', [$after]));
    }

    /**
     * What the movements card of a variant's page shows.
     *
     * @return array<string, mixed>
     */
    public static function cardData(ProductVariant $variant, bool $oob = false): array
    {
        return [
            'variant'   => $variant,
            'movements' => StockMovementRows::from(model(StockMovementModel::class, false)->latestFor((int) $variant->id, config(Stock::class)->historyLimit)),
            'reasons'   => StockReason::manualChoices(),
            'oob'       => $oob,
        ];
    }

    private function answer(ProductVariant $variant, string $context, bool $ok, string $message): RedirectResponse|ResponseInterface|string
    {
        $feedback = view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => $ok ? 'success' : 'danger', 'message' => $message]);

        if ($this->wantsFragment()) {
            if (! $ok) {
                // Leave the form as it is; the toast says what is wrong
                return $this->response->setHeader('HX-Reswap', 'none')->setBody($feedback);
            }

            if ($context === 'list') {
                return view('IgniterShop\Catalog\Views\Admin\stock\_row', ['row' => $this->rows([$variant])[0], 'threshold' => config(Stock::class)->lowStockThreshold]) . $feedback;
            }

            if ($context === 'product') {
                $card = ProductPriceCard::forProduct($variant->product_id);

                return view('IgniterShop\Catalog\Views\Admin\products\_price_card', ['card' => $card, 'form' => $card->formValues(), 'errors' => []]) . $feedback;
            }

            return view('IgniterShop\Catalog\Views\Admin\variants\_stock_card', self::cardData($variant, true)) . $feedback;
        }

        $redirect = match ($context) {
            'list'    => redirect()->to(url_to('admin-catalog-stock')),
            'product' => redirect()->to(url_to('admin-catalog-product-edit', $variant->product_id)),
            default   => redirect()->to(url_to('admin-catalog-variant-edit', $variant->product_id, $variant->id)),
        };

        return $redirect->with($ok ? 'message' : 'error', $message);
    }

    /**
     * One page of tracked variants for the filters (q, filter, page).
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function listing(array $params): array
    {
        $config    = config(Stock::class);
        $text      = static fn (string $key): string => is_string($params[$key] ?? null) ? trim($params[$key]) : '';
        $search    = $text('q');
        $filter    = in_array($text('filter'), self::FILTERS, true) ? $text('filter') : 'all';
        $page      = max(1, (int) $text('page'));
        $threshold = $config->lowStockThreshold;
        $model     = model(ProductVariantModel::class, false);

        $model->select('product_variants.*')
            ->join('products', 'products.id = product_variants.product_id')
            ->where('products.deleted_at')
            ->where('product_variants.track_stock', 1);

        if ($filter !== 'all') {
            // A made-to-order variant does not sell from stock
            $model->where('product_variants.availability', 'in_stock')
                ->where('product_variants.stock_on_hand <=', $filter === 'low' ? $threshold : 0);
        }

        if ($search !== '') {
            $model->groupStart()
                ->like('product_variants.sku', $search)
                ->orWhereIn('product_variants.product_id', static fn (BaseBuilder $builder): BaseBuilder => $builder
                    ->select('product_id')
                    ->from('product_translations')
                    ->like('name', $search))
                ->groupEnd();
        }

        /** @var list<ProductVariant> $variants */
        $variants = $model->orderBy('product_variants.stock_on_hand', 'ASC')
            ->orderBy('product_variants.id', 'ASC')
            ->paginate($config->perPage, 'default', $page);

        return [
            'search'    => $search,
            'filter'    => $filter,
            'threshold' => $threshold,
            'rows'      => $this->rows($variants),
            'page'      => $model->pager->getCurrentPage(),
            'pageCount' => $model->pager->getPageCount(),
            'total'     => $model->pager->getTotal(),
        ];
    }

    /**
     * @param list<ProductVariant> $variants
     *
     * @return list<array{id: int, productId: int, sku: string, product: string, label: string, stock: int, madeToOrder: bool, low: bool}>
     */
    private function rows(array $variants): array
    {
        if ($variants === []) {
            return [];
        }

        $labels    = $this->variantOptionLabels(array_map(static fn (ProductVariant $variant): int => (int) $variant->id, $variants));
        $names     = $this->productNames(array_values(array_unique(array_map(static fn (ProductVariant $variant): int => $variant->product_id, $variants))));
        $threshold = config(Stock::class)->lowStockThreshold;

        return array_map(static fn (ProductVariant $variant): array => [
            'id'          => (int) $variant->id,
            'productId'   => $variant->product_id,
            'sku'         => $variant->sku,
            'product'     => $names[$variant->product_id] ?? $variant->sku,
            'label'       => $labels[(int) $variant->id] ?? '',
            'stock'       => $variant->stock_on_hand,
            'madeToOrder' => $variant->isMadeToOrder(),
            'low'         => ! $variant->isMadeToOrder() && $variant->stock_on_hand <= $threshold,
        ], $variants);
    }

    /**
     * Product names in the default locale.
     *
     * @param list<int> $productIds
     *
     * @return array<int, string>
     */
    private function productNames(array $productIds): array
    {
        $rows = db_connect()->table('product_translations')
            ->select('product_id, name')
            ->whereIn('product_id', $productIds)
            ->where('locale', $this->defaultLocale())
            ->get()
            ->getResultArray();

        return array_map(strval(...), array_column($rows, 'name', 'product_id'));
    }

    private function findVariant(int $variantId): ProductVariant
    {
        $variant = model(ProductVariantModel::class, false)->find($variantId);

        if (! $variant instanceof ProductVariant) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $variant;
    }
}
