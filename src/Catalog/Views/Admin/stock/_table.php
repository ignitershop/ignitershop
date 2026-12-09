<?php

/**
 * @var list<array{id: int, productId: int, sku: string, product: string, label: string, stock: int, madeToOrder: bool, low: bool}> $rows
 * @var string                                                                                                                     $search
 * @var string                                                                                                                     $filter
 * @var int                                                                                                                        $threshold
 * @var int                                                                                                                        $page
 * @var int                                                                                                                        $pageCount
 * @var int                                                                                                                        $total
 */
$pageUrl = static fn (int $number): string => url_to('admin-catalog-stock') . '?' . http_build_query(array_filter(
    ['q' => $search, 'filter' => $filter === 'all' ? null : $filter, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
?>
<?php if ($rows === []): ?>
    <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'stack-2', 'title' => lang('Catalog.stock.empty'), 'filtered' => $search !== '' || $filter !== 'all', 'clearUrl' => url_to('admin-catalog-stock')], ['saveData' => false]); ?>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
            <tr>
                <th><?= lang('Catalog.stock.product'); ?></th>
                <th><?= lang('Catalog.fields.skuColumn'); ?></th>
                <th class="text-end"><?= lang('Catalog.stock.current'); ?></th>
                <th><?= lang('Catalog.stock.adjust'); ?></th>
                <th class="w-1"><span class="visually-hidden"><?= lang('App.admin.actions'); ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?= $this->setVar('row', $row)->include('IgniterShop\Catalog\Views\Admin\stock\_row'); ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<div class="card-footer d-flex align-items-center">
    <p class="m-0 text-secondary"><?= lang('Catalog.admin.total', [$total]); ?></p>
    <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => '#stock-table'], ['saveData' => false]); ?>
</div>
