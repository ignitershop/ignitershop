<?php

/**
 * Step 1 of the CSV import: the upload.
 *
 * @var array<string, string> $errors
 * @var int                   $maxMb
 * @var int                   $maxRows
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Catalog.admin.csv.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-catalog-products'); ?>"><?= lang('Catalog.admin.products.title'); ?></a></div>
        <h2 class="page-title"><?= lang('Catalog.admin.csv.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="row">
            <div class="col-lg-8">
                <?= view('IgniterShop\Catalog\Views\Admin\partials\errors', ['errors' => $errors], ['saveData' => false]); ?>
                <form method="post" action="<?= url_to('admin-catalog-products-import-preview'); ?>" enctype="multipart/form-data" class="card">
                    <?= csrf_field(); ?>
                    <div class="card-body">
                        <p><?= lang('Catalog.admin.csv.intro'); ?></p>
                        <ul class="text-secondary">
                            <li><?= lang('Catalog.admin.csv.columns'); ?></li>
                            <li><?= lang('Catalog.admin.csv.emptyCells'); ?></li>
                            <li><?= lang('Catalog.admin.csv.limits', [$maxMb, $maxRows]); ?></li>
                        </ul>
                        <label class="form-label required" for="csv-file"><?= lang('Catalog.admin.csv.file'); ?></label>
                        <input type="file" id="csv-file" name="csv_file"<?= field_aria('csv-file', false, isset($errors['csv_file'])); ?> accept=".csv,text/csv,text/plain" required
                               class="form-control<?= isset($errors['csv_file']) ? ' is-invalid' : ''; ?>">
                        <?php if (isset($errors['csv_file'])): ?>
                            <div class="invalid-feedback" id="csv-file-error"><?= esc($errors['csv_file']); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="card-footer d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><?= icon('eye'); ?><?= lang('Catalog.admin.csv.preview'); ?></button>
                        <a href="<?= url_to('admin-catalog-products'); ?>" class="btn btn-ghost-secondary"><?= lang('Catalog.admin.cancel'); ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
