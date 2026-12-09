<?php

/**
 * @var array<string, string> $statuses
 * @var string                $search
 * @var string                $status
 * @var string                $missing   locale the products lack, or empty
 * @var list<string>          $languages  enabled languages besides the default one
 * @var int                   $category   category filter (with everything below it), 0 for none
 * @var array<int, string>    $categories category id => path
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Catalog.admin.products.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang('Catalog.admin.products.title'); ?></h2>
            </div>
            <div class="col-auto ms-auto d-flex gap-2">
                <a href="<?= url_to('admin-catalog-products-import'); ?>" class="btn"><?= icon('file-import'); ?><?= lang('Catalog.admin.csv.import'); ?></a>
                <a href="<?= url_to('admin-catalog-product-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Catalog.admin.products.new'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card" x-data="productBulk">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-catalog-products'); ?>" class="row g-2" id="product-filters"
                      hx-get="<?= url_to('admin-catalog-products'); ?>"
                      hx-trigger="input changed delay:300ms from:#product-search, search from:#product-search, change from:#product-status, change from:#product-missing, change from:#product-category, submit"
                      hx-target="#products-table"
                      hx-push-url="true">
                    <div class="col-md-6">
                        <input type="search" id="product-search" name="q" value="<?= esc($search, 'attr'); ?>" class="form-control"
                               placeholder="<?= esc(lang('Catalog.admin.products.searchPlaceholder'), 'attr'); ?>"
                               aria-label="<?= esc(lang('Catalog.admin.products.searchPlaceholder'), 'attr'); ?>">
                    </div>
                    <div class="col-md-3">
                        <select id="product-status" name="status" class="form-select" aria-label="<?= esc(lang('Catalog.fields.status'), 'attr'); ?>">
                            <option value=""><?= lang('Catalog.admin.products.allStatuses'); ?></option>
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?= esc($value, 'attr'); ?>"<?= $value === $status ? ' selected' : ''; ?>><?= esc($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($categories !== []): ?>
                        <div class="col-md-3">
                            <select id="product-category" name="category" class="form-select" aria-label="<?= esc(lang('Catalog.admin.categories.title'), 'attr'); ?>">
                                <option value=""><?= lang('Catalog.admin.products.allCategories'); ?></option>
                                <?php foreach ($categories as $id => $path): ?>
                                    <option value="<?= $id; ?>"<?= $id === $category ? ' selected' : ''; ?>><?= esc($path); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <?php if ($languages !== []): ?>
                        <div class="col-md-3">
                            <select id="product-missing" name="missing" class="form-select" aria-label="<?= esc(lang('Catalog.admin.products.translations'), 'attr'); ?>">
                                <option value=""><?= lang('Catalog.admin.products.anyTranslation'); ?></option>
                                <?php foreach ($languages as $locale): ?>
                                    <option value="<?= esc($locale, 'attr'); ?>"<?= $locale === $missing ? ' selected' : ''; ?>><?= esc(lang('Catalog.admin.products.missingTranslation', [\IgniterShop\Core\Libraries\LanguageNames::name($locale)])); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Catalog.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <?php /* Each group posts to its own action (formaction for a page load, hx-post with htmx); the checked rows belong to this form */ ?>
            <form method="post" action="<?= url_to('admin-catalog-products-bulk-categories'); ?>" id="product-bulk" data-label="<?= esc(lang('Catalog.admin.products.bulkSelected'), 'attr'); ?>"
                  class="card-body border-bottom product-bulk" hidden x-bind:hidden="none"
                  hx-post="<?= url_to('admin-catalog-products-bulk-categories'); ?>" hx-target="#products-table" hx-include="#product-filters">
                <?= csrf_field(); ?>
                <?php /* A disabled default button: Enter in a field submits nothing, the admin picks the action */ ?>
                <button type="submit" class="d-none" disabled aria-hidden="true" tabindex="-1"></button>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="fw-medium me-2" x-text="selectedLabel"></span>
                    <?php if ($categories !== []): ?>
                        <div class="d-flex flex-wrap align-items-center gap-2 product-bulk-group">
                            <select name="bulk_category" class="form-select w-auto" aria-label="<?= esc(lang('Catalog.admin.products.bulkCategory'), 'attr'); ?>">
                                <option value=""><?= lang('Catalog.admin.products.bulkCategory'); ?></option>
                                <?php foreach ($categories as $id => $path): ?>
                                    <option value="<?= $id; ?>"><?= esc($path); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" name="bulk_action" value="add" class="btn"><?= icon('folder-plus'); ?><?= lang('Catalog.admin.products.bulkAdd'); ?></button>
                            <button type="submit" name="bulk_action" value="remove" class="btn"><?= icon('folder-minus'); ?><?= lang('Catalog.admin.products.bulkRemove'); ?></button>
                        </div>
                    <?php endif; ?>
                    <div class="d-flex flex-wrap align-items-center gap-2 product-bulk-group">
                        <select name="bulk_status" class="form-select w-auto" aria-label="<?= esc(lang('Catalog.admin.productTools.bulkStatus'), 'attr'); ?>">
                            <option value=""><?= lang('Catalog.admin.productTools.bulkStatus'); ?></option>
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?= esc($value, 'attr'); ?>"><?= esc($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn" formaction="<?= url_to('admin-catalog-products-bulk-status'); ?>"
                                hx-post="<?= url_to('admin-catalog-products-bulk-status'); ?>"
                                hx-confirm="<?= esc(lang('Catalog.admin.productTools.bulkStatusConfirm'), 'attr'); ?>"
                                data-confirm-tone="primary" data-confirm-label="<?= esc(lang('Catalog.admin.productTools.bulkStatusApply'), 'attr'); ?>"><?= icon('toggle-right'); ?><?= lang('Catalog.admin.productTools.bulkStatusApply'); ?></button>
                    </div>
                    <button type="button" class="btn btn-ghost-secondary ms-auto" x-on:click="clear()"><?= lang('Catalog.admin.cancel'); ?></button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2 product-bulk-group">
                    <span class="text-secondary me-1"><?= lang('Catalog.admin.productTools.bulkPrice'); ?></span>
                    <select name="price_direction" class="form-select w-auto" aria-label="<?= esc(lang('Catalog.admin.productTools.priceDirection'), 'attr'); ?>">
                        <option value="increase"><?= lang('Catalog.admin.productTools.increase'); ?></option>
                        <option value="decrease"><?= lang('Catalog.admin.productTools.decrease'); ?></option>
                    </select>
                    <input type="text" name="price_value" class="form-control w-auto product-bulk-amount" inputmode="decimal" autocomplete="off"
                           placeholder="10" aria-label="<?= esc(lang('Catalog.admin.productTools.priceValue'), 'attr'); ?>">
                    <select name="price_unit" class="form-select w-auto" aria-label="<?= esc(lang('Catalog.admin.productTools.priceUnit'), 'attr'); ?>">
                        <option value="percent">%</option>
                        <option value="amount"><?= esc(currency_symbol()); ?></option>
                    </select>
                    <button type="submit" class="btn" formaction="<?= url_to('admin-catalog-products-bulk-price'); ?>"
                            hx-post="<?= url_to('admin-catalog-products-bulk-price'); ?>"
                            hx-confirm="<?= esc(lang('Catalog.admin.productTools.bulkPriceConfirm'), 'attr'); ?>"
                            data-confirm-tone="primary" data-confirm-label="<?= esc(lang('Catalog.admin.productTools.bulkPriceApply'), 'attr'); ?>"><?= icon('coins'); ?><?= lang('Catalog.admin.productTools.bulkPriceApply'); ?></button>
                </div>
            </form>
            <div id="products-table">
                <?= $this->include('IgniterShop\Catalog\Views\Admin\products\_table'); ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
