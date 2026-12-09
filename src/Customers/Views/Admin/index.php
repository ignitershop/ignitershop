<?php

/**
 * @var array{q: string, account: string, consent: string, anonymised: string} $filters
 */
$flagSelect = static function (string $name, string $value, string $allLabel): string {
    $html = '<select id="customer-' . esc($name, 'attr') . '" name="' . esc($name, 'attr') . '" class="form-select" aria-label="' . esc(lang('Customers.admin.filters.' . $name), 'attr') . '">'
        . '<option value="">' . esc($allLabel) . '</option>';

    foreach (['yes', 'no'] as $option) {
        $html .= '<option value="' . $option . '"' . ($option === $value ? ' selected' : '') . '>'
            . esc(lang('Customers.admin.filters.' . $name . '_' . $option)) . '</option>';
    }

    return $html . '</select>';
};
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Customers.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Customers.admin.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-customers'); ?>" class="row g-2"
                      hx-get="<?= url_to('admin-customers'); ?>"
                      hx-trigger="input changed delay:300ms from:#customer-search, search from:#customer-search, change from:select, submit"
                      hx-target="#customers-table"
                      hx-push-url="true">
                    <div class="col-md-4">
                        <input type="search" id="customer-search" name="q" value="<?= esc($filters['q'], 'attr'); ?>" class="form-control"
                               placeholder="<?= esc(lang('Customers.admin.searchPlaceholder'), 'attr'); ?>"
                               aria-label="<?= esc(lang('Customers.admin.searchPlaceholder'), 'attr'); ?>">
                    </div>
                    <div class="col-md-2"><?= $flagSelect('account', $filters['account'], lang('Customers.admin.filters.account')); ?></div>
                    <div class="col-md-2"><?= $flagSelect('consent', $filters['consent'], lang('Customers.admin.filters.consent')); ?></div>
                    <div class="col-md-2"><?= $flagSelect('anonymised', $filters['anonymised'], lang('Customers.admin.filters.anonymised')); ?></div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Customers.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <div id="customers-table">
                <?= $this->include('IgniterShop\Customers\Views\Admin\_table'); ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
