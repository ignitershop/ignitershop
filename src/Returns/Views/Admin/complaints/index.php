<?php
/**
 * @var string                                        $status
 * @var string                                        $q
 * @var list<\IgniterShop\Returns\Enums\ComplaintStatus>  $statuses
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Returns.admin.complaints'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Returns.admin.complaints'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-complaints'); ?>" class="row g-2"
                      hx-get="<?= url_to('admin-complaints'); ?>" hx-target="#complaints-table" hx-swap="outerHTML" hx-push-url="true">
                    <div class="col-md-5">
                        <input type="search" name="q" value="<?= esc($q, 'attr'); ?>" class="form-control"
                               placeholder="<?= esc(lang('Returns.admin.searchPlaceholder'), 'attr'); ?>"
                               aria-label="<?= esc(lang('Returns.admin.searchPlaceholder'), 'attr'); ?>">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select" aria-label="<?= esc(lang('Returns.fields.status'), 'attr'); ?>">
                            <option value=""><?= lang('Returns.admin.allStatuses'); ?></option>
                            <?php foreach ($statuses as $case) : ?>
                                <option value="<?= esc($case->value, 'attr'); ?>"<?= $case->value === $status ? ' selected' : ''; ?>><?= esc($case->label()); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Returns.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <?= $this->include('IgniterShop\Returns\Views\Admin\complaints\_table'); ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
