<?php

/**
 * @var list<\IgniterShop\Payments\Entities\PaymentMethod> $methods
 * @var array<string, string>                         $drivers  code => label
 * @var array<string, string>                         $shipping shipping method code => name
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Payments.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= lang('Admin.menu.settings'); ?></div>
                <h2 class="page-title"><?= lang('Payments.admin.title'); ?></h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="<?= url_to('admin-payment-method-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Payments.admin.new'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <?php if ($methods === []): ?>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'credit-card', 'title' => lang('Payments.admin.empty'), 'action' => ['url' => url_to('admin-payment-method-new'), 'label' => lang('Payments.admin.new')]], ['saveData' => false]); ?>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Payments.admin.fields.name'); ?></th>
                            <th><?= lang('Payments.admin.fields.code'); ?></th>
                            <th><?= lang('Payments.admin.fields.driver'); ?></th>
                            <th class="text-end"><?= lang('Payments.admin.fields.fee'); ?></th>
                            <th><?= lang('Payments.admin.fields.allowed_shipping_codes'); ?></th>
                            <th><?= lang('Payments.admin.status'); ?></th>
                            <th class="text-end"><?= lang('Payments.admin.fields.position'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($methods as $method): ?>
                            <?php $allowed = $method->allowedShippingCodes(); ?>
                            <tr>
                                <td><a href="<?= url_to('admin-payment-method-edit', $method->id); ?>"><?= esc($method->name()); ?></a></td>
                                <td><code><?= esc($method->code); ?></code></td>
                                <td><?= esc($drivers[$method->driverCode()] ?? $method->driverCode()); ?></td>
                                <td class="text-end"><?= esc(format_money($method->feeGross())); ?></td>
                                <td>
                                    <?php if ($allowed === null): ?>
                                        <span class="text-secondary"><?= lang('Payments.admin.allShipping'); ?></span>
                                    <?php else: ?>
                                        <?= esc(implode(', ', array_map(static fn (string $code): string => $shipping[$code] ?? $code, $allowed))); ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($method->isActive()): ?>
                                        <span class="badge bg-green-lt"><?= lang('Payments.admin.active'); ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-lt"><?= lang('Payments.admin.inactive'); ?></span>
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
