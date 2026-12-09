<?php

/**
 * @var list<array<string, mixed>> $rows
 * @var string                     $search
 * @var string                     $status
 * @var string                     $missing
 * @var int                        $category
 * @var int                        $page
 * @var int                        $pageCount
 * @var int                        $total
 * @var array<string, string>      $statuses
 */
$pageUrl = static fn (int $number): string => url_to('admin-catalog-products') . '?' . http_build_query(array_filter(
    ['q' => $search, 'status' => $status, 'missing' => $missing, 'category' => $category > 0 ? $category : null, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
// The export takes the list as filtered, every page
$exportUrl = url_to('admin-catalog-products-export') . '?' . http_build_query(array_filter(
    ['q' => $search, 'status' => $status, 'missing' => $missing, 'category' => $category > 0 ? $category : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
?>
<?php if ($rows === []): ?>
    <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'package', 'title' => lang('Catalog.admin.products.empty'), 'filtered' => $search !== '' || $status !== '' || $missing !== '' || $category > 0, 'clearUrl' => url_to('admin-catalog-products'), 'action' => ['url' => url_to('admin-catalog-product-new'), 'label' => lang('Catalog.admin.products.new')]], ['saveData' => false]); ?>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
            <tr>
                <th class="w-1">
                    <input class="form-check-input m-0" type="checkbox" x-on:change="toggleAll($event)" aria-label="<?= esc(lang('Catalog.admin.products.selectAll'), 'attr'); ?>">
                </th>
                <th class="w-1"><span class="visually-hidden"><?= lang('Catalog.images.title'); ?></span></th>
                <th><?= lang('Catalog.fields.name'); ?></th>
                <th><?= lang('Catalog.fields.skuColumn'); ?></th>
                <th><?= lang('Catalog.fields.status'); ?></th>
                <th class="text-end"><?= lang('Catalog.fields.price_gross'); ?></th>
                <th class="text-end"><?= lang('Catalog.admin.variants.title'); ?></th>
                <th class="text-end"><?= lang('Catalog.fields.stock_on_hand'); ?></th>
                <th class="w-1"><span class="visually-hidden"><?= lang('Catalog.admin.productTools.actions'); ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?= view('IgniterShop\Catalog\Views\Admin\products\_row', ['row' => $row, 'statuses' => $statuses, 'editing' => '', 'value' => null, 'error' => ''], ['saveData' => false]); ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<div class="card-footer d-flex align-items-center">
    <p class="m-0 text-secondary"><?= lang('Catalog.admin.total', [$total]); ?></p>
    <?php if ($total > 0): ?>
        <a href="<?= esc($exportUrl, 'attr'); ?>" class="btn btn-sm btn-ghost-secondary ms-2" hx-boost="false" download><?= icon('file-export'); ?><?= lang('Catalog.admin.csv.export'); ?></a>
    <?php endif; ?>
    <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => '#products-table'], ['saveData' => false]); ?>
</div>
