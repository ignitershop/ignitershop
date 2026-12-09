<?php

/**
 * The page of a tax class: its rates (see _rates), its names and deleting it.
 *
 * @var \IgniterShop\Tax\Data\TaxClassSummary $class
 * @var string|null                           $deleteBlocker why the class cannot be deleted; null when it can
 * @var list<string>                          $locales       default first
 * @var array<string, string>                 $nameErrors    keyed names.<locale>
 * @var array<string, string>                 $names         locale => name
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $class->label; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-tax-classes'); ?>"><?= lang('Tax.admin.title'); ?></a></div>
                <h2 class="page-title"><?= esc($class->label); ?></h2>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="row">
            <div class="col-lg-8">
                <?= $this->include('IgniterShop\Tax\Views\Admin\_rates'); ?>
            </div>
            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-header">
                        <h3 class="card-title"><?= lang('Tax.admin.names'); ?></h3>
                    </div>
                    <div class="card-body">
                        <form method="post" action="<?= url_to('admin-tax-class-update', $class->code); ?>" novalidate>
                            <?= csrf_field(); ?>
                            <?= view('IgniterShop\Tax\Views\Admin\_names', ['names' => $names, 'errors' => $nameErrors, 'locales' => $locales]); ?>
                            <div class="mb-3">
                                <div class="form-label"><?= lang('Tax.fields.code'); ?></div>
                                <code><?= esc($class->code); ?></code>
                            </div>
                            <button type="submit" class="btn btn-primary"><?= lang('Tax.admin.save'); ?></button>
                        </form>
                    </div>
                </div>
                <details class="form-advanced">
                    <summary><?= lang('Tax.admin.advanced'); ?></summary>
                    <div class="form-advanced-body">
                        <?php if ($deleteBlocker !== null): ?>
                            <p class="text-secondary"><?= esc($deleteBlocker); ?></p>
                        <?php else: ?>
                            <p class="text-secondary"><?= lang('Tax.admin.hints.delete'); ?></p>
                            <form method="post" action="<?= url_to('admin-tax-class-delete', $class->code); ?>" class="mb-3"
                                  hx-boost="true" hx-confirm="<?= esc(lang('Tax.admin.deleteConfirm', [$class->label]), 'attr'); ?>">
                                <?= csrf_field(); ?>
                                <button type="submit" class="btn btn-outline-danger"><?= icon('trash'); ?><?= lang('Tax.admin.delete'); ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </details>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $nameErrors !== [] || $changeErrors !== [] || array_filter(array_column($planned, 'errors')) !== []); // shown above, so the layout adds no error toast ?>
