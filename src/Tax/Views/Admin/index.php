<?php

/**
 * @var list<\IgniterShop\Tax\Data\TaxClassSummary> $classes
 * @var bool                                        $vatPayer
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Tax.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= lang('Admin.menu.settings'); ?></div>
                <h2 class="page-title"><?= lang('Tax.admin.title'); ?></h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="<?= url_to('admin-tax-class-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Tax.admin.new'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if (! $vatPayer): ?>
            <div class="alert alert-info" role="status"><?= lang('Tax.admin.notVatPayer'); ?></div>
        <?php endif; ?>
        <div class="card">
            <?php if ($classes === []): ?>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'receipt-tax', 'title' => lang('Tax.admin.empty'), 'action' => ['url' => url_to('admin-tax-class-new'), 'label' => lang('Tax.admin.new')]], ['saveData' => false]); ?>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Tax.fields.name'); ?></th>
                            <th><?= lang('Tax.fields.code'); ?></th>
                            <th class="text-end"><?= lang('Tax.admin.currentRate'); ?></th>
                            <th><?= lang('Tax.fields.valid_from'); ?></th>
                            <th><?= lang('Tax.admin.planned'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($classes as $class): ?>
                            <tr>
                                <td><a href="<?= url_to('admin-tax-class', $class->code); ?>"><?= esc($class->label); ?></a></td>
                                <td><code><?= esc($class->code); ?></code></td>
                                <?php if ($class->current === null): ?>
                                    <td class="text-end"><span class="badge bg-red-lt"><?= lang('Tax.admin.noRate'); ?></span></td>
                                    <td>—</td>
                                <?php else: ?>
                                    <td class="text-end"><?= esc(lang('Tax.admin.percent', [$class->current->rateLabel()])); ?></td>
                                    <td class="text-secondary"><?= esc(format_date($class->current->valid_from)); ?></td>
                                <?php endif; ?>
                                <td>
                                    <?php if ($class->upcoming === []): ?>
                                        —
                                    <?php else: ?>
                                        <?php foreach ($class->upcoming as $period): ?>
                                            <div><span class="badge bg-azure-lt"><?= esc(lang('Tax.admin.plannedChange', [$period->rateLabel(), format_date($period->valid_from)])); ?></span></div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <p class="text-secondary mt-3"><?= lang('Tax.admin.listHint'); ?></p>
    </div>
</div>
<?= $this->endSection(); ?>
