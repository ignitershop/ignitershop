<?php

use IgniterShop\Shipping\Libraries\Weight;

/**
 * @var list<\IgniterShop\Shipping\Entities\ShippingMethod> $methods
 * @var array<string, string>                          $drivers code => label
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Shipping.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= lang('Admin.menu.settings'); ?></div>
                <h2 class="page-title"><?= lang('Shipping.admin.title'); ?></h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="<?= url_to('admin-shipping-method-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Shipping.admin.new'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <?php if ($methods === []): ?>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'truck', 'title' => lang('Shipping.admin.empty'), 'action' => ['url' => url_to('admin-shipping-method-new'), 'label' => lang('Shipping.admin.new')]], ['saveData' => false]); ?>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Shipping.admin.fields.name'); ?></th>
                            <th><?= lang('Shipping.admin.fields.code'); ?></th>
                            <th><?= lang('Shipping.admin.fields.driver'); ?></th>
                            <th class="text-end"><?= lang('Shipping.admin.fields.price'); ?></th>
                            <th class="text-end"><?= lang('Shipping.admin.fields.free_from'); ?></th>
                            <th><?= lang('Shipping.admin.constraints'); ?></th>
                            <th><?= lang('Shipping.admin.status'); ?></th>
                            <th class="text-end"><?= lang('Shipping.admin.fields.position'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($methods as $method): ?>
                            <?php
                            $constraints = array_filter([
                                $method->minOrderGross() === null ? null : lang('Shipping.admin.list.minOrder', [format_money($method->minOrderGross())]),
                                $method->maxOrderGross() === null ? null : lang('Shipping.admin.list.maxOrder', [format_money($method->maxOrderGross())]),
                                $method->maxWeightGrams() === null ? null : lang('Shipping.admin.list.maxWeight', [Weight::toKilograms($method->maxWeightGrams(), service('request')->getLocale() === 'en' ? '.' : ',')]),
                                $method->countries() === null ? null : implode(', ', $method->countries()),
                            ]);
                            ?>
                            <tr>
                                <td><a href="<?= url_to('admin-shipping-method-edit', $method->id); ?>"><?= esc($method->name()); ?></a></td>
                                <td><code><?= esc($method->code); ?></code></td>
                                <td><?= esc($drivers[$method->driverCode()] ?? $method->driverCode()); ?></td>
                                <td class="text-end"><?= esc(format_money($method->priceGross())); ?></td>
                                <td class="text-end"><?= $method->freeFromGross() === null ? '—' : esc(format_money($method->freeFromGross())); ?></td>
                                <td class="text-secondary"><?= $constraints === [] ? '—' : esc(implode(' · ', $constraints)); ?></td>
                                <td>
                                    <?php if ($method->isActive()): ?>
                                        <span class="badge bg-green-lt"><?= lang('Shipping.admin.active'); ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-lt"><?= lang('Shipping.admin.inactive'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?= esc((string) $method->position); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
