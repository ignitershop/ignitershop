<?php

/**
 * @var list<array<string, mixed>> $rows
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Catalog.admin.options.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang('Catalog.admin.options.title'); ?></h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="<?= url_to('admin-catalog-option-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Catalog.admin.options.new'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <?php if ($rows === []): ?>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'adjustments-horizontal', 'title' => lang('Catalog.admin.options.empty'), 'action' => ['url' => url_to('admin-catalog-option-new'), 'label' => lang('Catalog.admin.options.new')]], ['saveData' => false]); ?>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Catalog.fields.name'); ?></th>
                            <th><?= lang('Catalog.fields.code'); ?></th>
                            <th class="text-end"><?= lang('Catalog.fields.position'); ?></th>
                            <th class="text-end"><?= lang('Catalog.admin.optionValues.title'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><a href="<?= url_to('admin-catalog-option-edit', $row['id']); ?>"><?= esc($row['name']); ?></a></td>
                                <td><code><?= esc($row['code']); ?></code></td>
                                <td class="text-end"><?= esc((string) $row['position']); ?></td>
                                <td class="text-end"><?= esc((string) $row['valueCount']); ?></td>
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
