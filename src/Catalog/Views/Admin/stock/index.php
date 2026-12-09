<?php

/**
 * @var string $search
 * @var string $filter    all, low or out
 * @var int    $threshold the low-stock threshold
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Catalog.stock.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang('Catalog.stock.title'); ?></h2>
                <div class="text-secondary mt-1"><?= lang('Catalog.stock.pageHint'); ?></div>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-catalog-stock'); ?>" class="row g-2" id="stock-filters"
                      hx-get="<?= url_to('admin-catalog-stock'); ?>"
                      hx-trigger="input changed delay:300ms from:#stock-search, search from:#stock-search, change from:#stock-filter, submit"
                      hx-target="#stock-table"
                      hx-push-url="true">
                    <div class="col-md-6">
                        <input type="search" id="stock-search" name="q" value="<?= esc($search, 'attr'); ?>" class="form-control"
                               placeholder="<?= esc(lang('Catalog.stock.search'), 'attr'); ?>"
                               aria-label="<?= esc(lang('Catalog.stock.search'), 'attr'); ?>">
                    </div>
                    <div class="col-md-4">
                        <select id="stock-filter" name="filter" class="form-select" aria-label="<?= esc(lang('Catalog.stock.filter'), 'attr'); ?>">
                            <option value="all"<?= $filter === 'all' ? ' selected' : ''; ?>><?= lang('Catalog.stock.all'); ?></option>
                            <option value="low"<?= $filter === 'low' ? ' selected' : ''; ?>><?= lang('Catalog.stock.low', [$threshold]); ?></option>
                            <option value="out"<?= $filter === 'out' ? ' selected' : ''; ?>><?= lang('Catalog.stock.out'); ?></option>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Catalog.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <div id="stock-table">
                <?= $this->include('IgniterShop\Catalog\Views\Admin\stock\_table'); ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
