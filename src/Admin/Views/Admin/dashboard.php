<?php

/**
 * @var array{
 *     kpis: array<string, array{orders: int, gross: int, net: int, average: int}>,
 *     unpaid: array{orders: int, gross: int},
 *     toShip: int,
 *     topProducts: list<array{sku: string, name: string, variant: string|null, quantity: int, gross: int}>,
 *     latestOrders: list<\IgniterShop\Admin\Data\DashboardOrder>
 * }|null $sales
 * @var list<array{product_id: int, variant_id: int, sku: string, name: string, stock: int}>|null $lowStock
 * @var int $threshold
 * @var list<IgniterShop\Admin\Data\DashboardNotice> $notices
 * @var array<string, mixed>|null $chart
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Admin.dashboard.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Admin.dashboard.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php foreach ($notices as $notice): ?>
            <div class="alert alert-<?= esc($notice->type, 'attr'); ?> d-flex align-items-start gap-2" role="status">
                <span class="alert-icon"><?= icon($notice->icon); ?></span>
                <div class="flex-fill">
                    <h4 class="alert-title"><?= esc($notice->title); ?></h4>
                    <div class="text-secondary"><?= esc($notice->text); ?></div>
                </div>
                <?php if ($notice->url !== null): ?>
                    <a href="<?= esc($notice->url, 'attr'); ?>" class="btn btn-sm"><?= esc($notice->action ?? lang('Admin.dashboard.noticeOpen')); ?></a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if ($sales === null && $lowStock === null): ?>
            <div class="card">
                <div class="card-body"><?= lang('Admin.dashboard.welcome'); ?></div>
            </div>
        <?php endif; ?>

        <?php if ($sales !== null): ?>
            <div class="row row-deck row-cards mb-3" data-kpis>
                <?php foreach ($sales['kpis'] as $period => $kpi): ?>
                    <div class="col-md-4">
                        <div class="card" data-kpi="<?= esc($period, 'attr'); ?>">
                            <div class="card-body">
                                <div class="subheader"><?= lang('Admin.dashboard.periods.' . $period); ?></div>
                                <div class="h1 mb-1" data-kpi-gross><?= esc(format_money($kpi['gross'])); ?></div>
                                <div class="text-secondary mb-2"><?= esc(lang('Admin.dashboard.net', [format_money($kpi['net'])])); ?></div>
                                <dl class="row mb-0 small">
                                    <dt class="col-7 fw-normal text-secondary"><?= lang('Admin.dashboard.orders'); ?></dt>
                                    <dd class="col-5 text-end mb-0" data-kpi-orders><?= $kpi['orders']; ?></dd>
                                    <dt class="col-7 fw-normal text-secondary"><?= lang('Admin.dashboard.average'); ?></dt>
                                    <dd class="col-5 text-end mb-0" data-kpi-average><?= esc(format_money($kpi['average'])); ?></dd>
                                </dl>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="row row-deck row-cards mb-3">
                <div class="col-md-6">
                    <a href="<?= esc(url_to('admin-orders') . '?quick=unpaid', 'attr'); ?>" class="card card-link" data-unpaid>
                        <div class="card-body">
                            <div class="subheader"><?= lang('Admin.dashboard.unpaidTransfers'); ?></div>
                            <div class="h1 mb-1"><?= $sales['unpaid']['orders']; ?></div>
                            <div class="text-secondary"><?= esc(lang('Admin.dashboard.outstanding', [format_money($sales['unpaid']['gross'])])); ?></div>
                        </div>
                    </a>
                </div>
                <div class="col-md-6">
                    <a href="<?= esc(url_to('admin-orders') . '?quick=toShip', 'attr'); ?>" class="card card-link" data-to-ship>
                        <div class="card-body">
                            <div class="subheader"><?= lang('Admin.dashboard.toShip'); ?></div>
                            <div class="h1 mb-1"><?= $sales['toShip']; ?></div>
                            <div class="text-secondary"><?= lang('Admin.dashboard.toShipHint'); ?></div>
                        </div>
                    </a>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">
                    <h3 class="card-title"><?= lang('Admin.dashboard.chartTitle'); ?></h3>
                </div>
                <?php if (array_sum(array_column($chart['bars'], 'gross')) === 0): ?>
                    <div class="card-body text-secondary" data-revenue-empty><?= lang('Admin.dashboard.noSales'); ?></div>
                <?php else: ?>
                    <div class="card-body">
                        <?= $this->include('IgniterShop\Admin\Views\Admin\_revenue_chart'); ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="row row-cards">
            <?php if ($sales !== null): ?>
                <div class="col-lg-6">
                    <div class="card" data-top-products>
                        <div class="card-header"><h3 class="card-title"><?= lang('Admin.dashboard.topProducts'); ?></h3></div>
                        <?php if ($sales['topProducts'] === []): ?>
                            <div class="card-body text-secondary"><?= lang('Admin.dashboard.noSales'); ?></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-vcenter card-table">
                                    <thead>
                                    <tr>
                                        <th><?= lang('Admin.dashboard.product'); ?></th>
                                        <th class="text-end"><?= lang('Admin.dashboard.quantity'); ?></th>
                                        <th class="text-end"><?= lang('Admin.dashboard.revenue'); ?></th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($sales['topProducts'] as $product): ?>
                                        <tr>
                                            <td>
                                                <?= esc($product['name']); ?>
                                                <div class="text-secondary small"><code><?= esc($product['sku']); ?></code><?= $product['variant'] === null ? '' : ' · ' . esc($product['variant']); ?></div>
                                            </td>
                                            <td class="text-end"><?= $product['quantity']; ?></td>
                                            <td class="text-end"><?= esc(format_money($product['gross'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($lowStock !== null): ?>
                <div class="col-lg-6">
                    <div class="card" data-low-stock>
                        <div class="card-header"><h3 class="card-title"><?= esc(lang('Admin.dashboard.lowStock', [$threshold])); ?></h3></div>
                        <?php if ($lowStock === []): ?>
                            <div class="card-body text-secondary"><?= lang('Admin.dashboard.noLowStock'); ?></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-vcenter card-table">
                                    <thead>
                                    <tr>
                                        <th><?= lang('Admin.dashboard.product'); ?></th>
                                        <th class="text-end"><?= lang('Admin.dashboard.stock'); ?></th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($lowStock as $variant): ?>
                                        <tr>
                                            <td>
                                                <a href="<?= url_to('admin-catalog-variant-edit', $variant['product_id'], $variant['variant_id']); ?>"><?= esc($variant['name']); ?></a>
                                                <div class="text-secondary small"><code><?= esc($variant['sku']); ?></code></div>
                                            </td>
                                            <td class="text-end<?= $variant['stock'] <= 0 ? ' text-danger fw-bold' : ''; ?>"><?= $variant['stock']; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($sales !== null): ?>
                <div class="col-12">
                    <div class="card" data-latest-orders>
                        <div class="card-header">
                            <h3 class="card-title"><?= lang('Admin.dashboard.latestOrders'); ?></h3>
                            <div class="card-actions"><a href="<?= url_to('admin-orders'); ?>"><?= lang('Admin.dashboard.allOrders'); ?></a></div>
                        </div>
                        <?php if ($sales['latestOrders'] === []): ?>
                            <div class="card-body text-secondary"><?= lang('Admin.dashboard.noOrders'); ?></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-vcenter card-table">
                                    <thead>
                                    <tr>
                                        <th><?= lang('Orders.fields.number'); ?></th>
                                        <th><?= lang('Orders.fields.placed_at'); ?></th>
                                        <th><?= lang('Orders.fields.customer'); ?></th>
                                        <th><?= lang('Orders.fields.status'); ?></th>
                                        <th><?= lang('Orders.fields.payment_status'); ?></th>
                                        <th class="text-end"><?= lang('Orders.fields.total'); ?></th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($sales['latestOrders'] as $order): ?>
                                        <tr>
                                            <td><a href="<?= url_to('admin-order-show', $order->id); ?>"><?= esc($order->number); ?></a></td>
                                            <td><?= esc($order->placedAt->toLocalizedString(lang('App.formats.dateTime'))); ?></td>
                                            <td><?= esc($order->customerName); ?><div class="text-secondary"><?= esc($order->email); ?></div></td>
                                            <td><span class="badge <?= esc($order->statusBadge, 'attr'); ?>"><?= esc($order->statusLabel); ?></span></td>
                                            <td><span class="badge <?= esc($order->paymentStatusBadge, 'attr'); ?>"><?= esc($order->paymentStatusLabel); ?></span></td>
                                            <td class="text-end"><?= esc(format_money($order->totalGross)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($sales !== null): ?>
            <p class="text-secondary small mt-3 mb-0" data-rules><?= lang('Admin.dashboard.rules', [esc(config('App')->appTimezone)]); ?></p>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection(); ?>
