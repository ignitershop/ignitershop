<?php

/**
 * The order list: rows with checkboxes for the bulk bar (they belong to the
 * print form, the status form takes them with hx-include) and the paging.
 * Swapped on its own after a bulk status change.
 *
 * @var list<\IgniterShop\Orders\Entities\Order>                     $orders
 * @var int                                                      $total
 * @var int                                                      $page
 * @var int                                                      $pageCount
 * @var array{status: string, payment_status: string, q: string, quick: string} $filters
 */
$pageUrl = static fn (int $number): string => url_to('admin-orders') . '?' . http_build_query(array_filter(
    [...$filters, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
?>
<?php if ($orders === []): ?>
    <div class="empty">
        <div class="empty-icon"><?= icon('shopping-cart'); ?></div>
        <p class="empty-title"><?= lang('Orders.admin.empty'); ?></p>
    </div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
            <tr>
                <th class="w-1">
                    <input class="form-check-input m-0" type="checkbox" x-on:change="toggleAll($event)" aria-label="<?= esc(lang('Orders.bulk.selectAll'), 'attr'); ?>">
                </th>
                <th><?= lang('Orders.fields.number'); ?></th>
                <th><?= lang('Orders.fields.placed_at'); ?></th>
                <th><?= lang('Orders.fields.customer'); ?></th>
                <th><?= lang('Orders.fields.status'); ?></th>
                <th><?= lang('Orders.fields.payment_status'); ?></th>
                <th class="text-end"><?= lang('Orders.fields.total'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($orders as $order): ?>
                <tr>
                    <td>
                        <input class="form-check-input m-0" type="checkbox" name="order_ids[]" value="<?= esc((string) $order->id, 'attr'); ?>" form="order-print"
                               x-on:change="count()" aria-label="<?= esc(lang('Orders.bulk.select', [$order->number]), 'attr'); ?>">
                    </td>
                    <td><a href="<?= url_to('admin-order-show', $order->id); ?>"><?= esc($order->number); ?></a></td>
                    <td><?= esc($order->placed_at->toLocalizedString(lang('App.formats.dateTime'))); ?></td>
                    <td><?= esc($order->billing_address['name'] ?? ''); ?><div class="text-secondary"><?= esc($order->email); ?></div></td>
                    <td><span class="badge <?= esc($order->status()->badge(), 'attr'); ?>"><?= esc($order->status()->label()); ?></span></td>
                    <td><span class="badge <?= esc($order->paymentStatus()->badge(), 'attr'); ?>"><?= esc($order->paymentStatus()->label()); ?></span></td>
                    <td class="text-end"><?= esc(format_money($order->total_gross)); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<div class="card-footer d-flex align-items-center">
    <p class="m-0 text-secondary"><?= lang('Orders.admin.total', [$total]); ?></p>
    <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => '#orders-table'], ['saveData' => false]); ?>
</div>
