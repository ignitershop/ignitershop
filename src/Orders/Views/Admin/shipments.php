<?php

/**
 * Orders to ship with their shipments, for every carrier.
 *
 * @var list<\IgniterShop\Orders\Entities\Order>                $orders
 * @var array<int, \IgniterShop\Orders\Entities\OrderShipment> $shipments by order id
 * @var array<string, string>                               $carriers  code => name
 * @var list<\IgniterShop\Shipping\Enums\ShipmentStatus>        $statuses
 * @var array{carrier: string, status: string}              $filters
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Orders.shipments.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-orders'); ?>"><?= lang('Orders.admin.title'); ?></a></div>
        <h2 class="page-title"><?= lang('Orders.shipments.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-shipments'); ?>" class="row g-2">
                    <div class="col-md-4">
                        <select name="carrier" class="form-select" aria-label="<?= esc(lang('Orders.shipments.fields.carrier'), 'attr'); ?>">
                            <option value=""><?= lang('Orders.shipments.allCarriers'); ?></option>
                            <?php foreach ($carriers as $code => $name): ?>
                                <option value="<?= esc($code, 'attr'); ?>"<?= $code === $filters['carrier'] ? ' selected' : ''; ?>><?= esc($name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <select name="status" class="form-select" aria-label="<?= esc(lang('Orders.shipments.fields.status'), 'attr'); ?>">
                            <option value=""><?= lang('Orders.shipments.openOrders'); ?></option>
                            <option value="none"<?= $filters['status'] === 'none' ? ' selected' : ''; ?>><?= lang('Orders.shipments.none'); ?></option>
                            <?php foreach ($statuses as $status): ?>
                                <option value="<?= esc($status->value, 'attr'); ?>"<?= $status->value === $filters['status'] ? ' selected' : ''; ?>><?= esc($status->label()); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Orders.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <form method="post" action="<?= url_to('admin-shipments-bulk'); ?>" hx-boost="false" x-data="selectAll">
                <?= csrf_field(); ?>
                <?php if ($orders === []): ?>
                    <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'truck-delivery', 'title' => lang('Orders.shipments.empty'), 'filtered' => $filters['carrier'] !== '' || $filters['status'] !== '', 'clearUrl' => url_to('admin-shipments')], ['saveData' => false]); ?>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table">
                            <thead>
                            <tr>
                                <th class="w-1">
                                    <input class="form-check-input m-0" type="checkbox" x-on:change="toggleAll($event)" aria-label="<?= esc(lang('Orders.shipments.selectAll'), 'attr'); ?>">
                                </th>
                                <th><?= lang('Orders.fields.number'); ?></th>
                                <th><?= lang('Orders.fields.placed_at'); ?></th>
                                <th><?= lang('Orders.fields.status'); ?></th>
                                <th><?= lang('Orders.fields.shipping'); ?></th>
                                <th class="text-end"><?= lang('Orders.fields.total'); ?></th>
                                <th><?= lang('Orders.shipments.fields.number'); ?></th>
                                <th><?= lang('Orders.shipments.fields.status'); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($orders as $order): ?>
                                <?php $shipment = $shipments[$order->id] ?? null; ?>
                                <tr>
                                    <td><input type="checkbox" class="form-check-input" name="orders[]" value="<?= esc((string) $order->id, 'attr'); ?>" aria-label="<?= esc(lang('Orders.shipments.selectOrder', [$order->number]), 'attr'); ?>"></td>
                                    <td><a href="<?= url_to('admin-order-show', $order->id); ?>"><?= esc($order->number); ?></a></td>
                                    <td><?= esc($order->placed_at->toLocalizedString(lang('App.formats.dateTime'))); ?></td>
                                    <td><?= esc($order->status()->label()); ?></td>
                                    <td><?= esc($order->shipping_method_name); ?></td>
                                    <td class="text-end"><?= esc(format_money($order->total_gross)); ?></td>
                                    <td class="font-monospace"><?= esc($shipment?->displayNumber() ?? '—'); ?></td>
                                    <td><?= esc($shipment !== null ? $shipment->statusText() : lang('Orders.shipments.none')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer d-flex flex-wrap gap-2">
                        <button type="submit" name="action" value="create" class="btn btn-primary"><?= lang('Orders.shipments.bulkCreate'); ?></button>
                        <button type="submit" name="action" value="labels" class="btn"><?= lang('Orders.shipments.bulkLabels'); ?></button>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
