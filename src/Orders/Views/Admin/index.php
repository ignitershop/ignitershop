<?php

/**
 * @var list<\IgniterShop\Orders\Entities\Order>                                 $orders
 * @var int                                                                  $total
 * @var int                                                                  $page
 * @var int                                                                  $pageCount
 * @var array{status: string, payment_status: string, q: string, quick: string} $filters
 * @var list<\IgniterShop\Orders\Enums\Status>                                   $statuses
 * @var list<\IgniterShop\Orders\Enums\PaymentStatus>                            $paymentStatuses
 * @var list<string>                                                         $quickFilters
 * @var array<string, int>                                                   $quickCounts
 * @var list<\IgniterShop\Orders\Enums\Status>                                   $bulkStatuses
 * @var int                                                                  $printLimit
 */
$noFilter = $filters['status'] === '' && $filters['payment_status'] === '' && $filters['quick'] === '';
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Orders.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col"><h2 class="page-title"><?= lang('Orders.admin.title'); ?></h2></div>
            <div class="col-auto"><a href="<?= url_to('admin-shipments'); ?>" class="btn"><?= icon('truck-delivery'); ?><?= lang('Orders.shipments.title'); ?></a></div>
            <?php if (auth()->user()?->can('admin.settings') === true): ?>
                <div class="col-auto"><a href="<?= url_to('admin-order-settings'); ?>" class="btn"><?= icon('settings'); ?><?= lang('Orders.settings.title'); ?></a></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="<?= esc(lang('Orders.quick.label'), 'attr'); ?>" data-quick-filters>
            <a href="<?= url_to('admin-orders'); ?>" class="btn btn-sm btn-pill<?= $noFilter ? ' btn-primary' : ''; ?>"<?= $noFilter ? ' aria-current="page"' : ''; ?>><?= lang('Orders.quick.all'); ?></a>
            <?php foreach ($quickFilters as $name): ?>
                <?php $active = $name === $filters['quick']; ?>
                <a href="<?= esc(url_to('admin-orders') . '?quick=' . $name, 'attr'); ?>"
                   class="btn btn-sm btn-pill<?= $active ? ' btn-primary' : ''; ?>"<?= $active ? ' aria-current="page"' : ''; ?>>
                    <?= lang('Orders.quick.' . $name); ?><span class="badge ms-2<?= $active ? ' bg-white text-primary' : ''; ?>" data-quick-count><?= $quickCounts[$name] ?? 0; ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="card" x-data="orderBulk">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-orders'); ?>" class="row g-2" id="order-filters"
                      hx-get="<?= url_to('admin-orders'); ?>"
                      hx-trigger="input changed delay:300ms from:#order-search, search from:#order-search, change from:#order-status, change from:#order-payment-status, submit"
                      hx-target="#orders-table"
                      hx-push-url="true">
                    <?php if ($filters['quick'] !== ''): ?>
                        <input type="hidden" name="quick" value="<?= esc($filters['quick'], 'attr'); ?>">
                    <?php endif; ?>
                    <div class="col-md-5">
                        <input type="search" id="order-search" name="q" value="<?= esc($filters['q'], 'attr'); ?>" class="form-control"
                               placeholder="<?= esc(lang('Orders.admin.searchPlaceholder'), 'attr'); ?>"
                               aria-label="<?= esc(lang('Orders.admin.searchPlaceholder'), 'attr'); ?>">
                    </div>
                    <div class="col-md-3">
                        <select id="order-status" name="status" class="form-select" aria-label="<?= esc(lang('Orders.fields.status'), 'attr'); ?>">
                            <option value=""><?= lang('Orders.admin.allStatuses'); ?></option>
                            <?php foreach ($statuses as $status): ?>
                                <option value="<?= esc($status->value, 'attr'); ?>"<?= $status->value === $filters['status'] ? ' selected' : ''; ?>><?= esc($status->label()); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select id="order-payment-status" name="payment_status" class="form-select" aria-label="<?= esc(lang('Orders.fields.payment_status'), 'attr'); ?>">
                            <option value=""><?= lang('Orders.admin.allPaymentStatuses'); ?></option>
                            <?php foreach ($paymentStatuses as $status): ?>
                                <option value="<?= esc($status->value, 'attr'); ?>"<?= $status->value === $filters['payment_status'] ? ' selected' : ''; ?>><?= esc($status->label()); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Orders.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <div class="card-body border-bottom d-flex flex-wrap align-items-center gap-2" id="order-bulk"
                 data-label="<?= esc(lang('Orders.bulk.selected'), 'attr'); ?>" hidden x-bind:hidden="none">
                <span class="fw-medium me-2" x-text="selectedLabel"></span>
                <form method="post" action="<?= url_to('admin-orders-bulk-status'); ?>" class="d-flex flex-wrap gap-2"
                      hx-post="<?= url_to('admin-orders-bulk-status'); ?>" hx-target="#orders-table"
                      hx-include="#order-filters, [form='order-print'][name='order_ids[]']"
                      hx-confirm="<?= esc(lang('Orders.bulk.confirm'), 'attr'); ?>">
                    <?= csrf_field(); ?>
                    <select name="bulk_status" class="form-select w-auto" required aria-label="<?= esc(lang('Orders.bulk.status'), 'attr'); ?>">
                        <option value=""><?= lang('Orders.bulk.status'); ?></option>
                        <?php foreach ($bulkStatuses as $status): ?>
                            <option value="<?= esc($status->value, 'attr'); ?>"><?= esc($status->label()); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn"><?= icon('progress'); ?><?= lang('Orders.bulk.changeStatus'); ?></button>
                </form>
                <form method="post" action="<?= url_to('admin-orders-bulk-payment'); ?>"
                      hx-post="<?= url_to('admin-orders-bulk-payment'); ?>" hx-target="#orders-table"
                      hx-include="#order-filters, [form='order-print'][name='order_ids[]']"
                      hx-confirm="<?= esc(lang('Orders.bulk.confirmPaid'), 'attr'); ?>"
                      data-confirm-tone="primary" data-confirm-label="<?= esc(lang('Orders.bulk.markPaid'), 'attr'); ?>">
                    <?= csrf_field(); ?>
                    <button type="submit" class="btn" data-bulk-paid><?= icon('cash'); ?><?= lang('Orders.bulk.markPaid'); ?></button>
                </form>
                <form method="get" action="<?= url_to('admin-orders-packing-slips'); ?>" id="order-print" target="_blank" hx-boost="false" class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn"><?= icon('printer'); ?><?= lang('Orders.print.packingSlips'); ?></button>
                    <button type="submit" class="btn" formaction="<?= url_to('admin-orders-pick-list'); ?>"><?= icon('list-check'); ?><?= lang('Orders.print.pickList'); ?></button>
                </form>
                <span class="text-secondary small"><?= lang('Orders.bulk.limit', [$printLimit]); ?></span>
                <button type="button" class="btn btn-ghost-secondary ms-auto" x-on:click="clear()"><?= lang('Orders.bulk.cancel'); ?></button>
            </div>
            <div id="orders-table">
                <?= $this->include('IgniterShop\Orders\Views\Admin\_table'); ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
