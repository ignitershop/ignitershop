<?php

/**
 * The category tree: drag to reorder or move under another category, fold
 * branches, search, show or hide a category with its switch
 * (public/assets/js/category-tree.js).
 *
 * @var list<array<string, mixed>> $tree
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Catalog.admin.categories.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang('Catalog.admin.categories.title'); ?></h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="<?= url_to('admin-catalog-category-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Catalog.admin.categories.new'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <?php if ($tree === []): ?>
                <div class="empty">
                    <div class="empty-icon"><?= icon('category'); ?></div>
                    <p class="empty-title"><?= lang('Catalog.admin.categories.empty'); ?></p>
                    <p class="empty-subtitle text-secondary"><?= lang('Catalog.admin.categories.emptyHint'); ?></p>
                    <div class="empty-action">
                        <a href="<?= url_to('admin-catalog-category-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Catalog.admin.categories.new'); ?></a>
                    </div>
                </div>
            <?php else: ?>
                <div class="category-tree" x-data="categoryTree" x-bind:class="{ 'is-filtering': filtering }">
                    <div class="card-header gap-2 flex-wrap">
                        <div class="input-icon flex-fill category-search">
                            <span class="input-icon-addon"><?= icon('search'); ?></span>
                            <input type="search" class="form-control" x-on:input="filter($event)"
                                   placeholder="<?= esc(lang('Catalog.admin.categories.search'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.categories.search'), 'attr'); ?>">
                        </div>
                        <div class="btn-list">
                            <button type="button" class="btn" x-on:click="expandAll()"><?= icon('arrows-vertical'); ?><?= lang('Catalog.admin.categories.expandAll'); ?></button>
                            <button type="button" class="btn" x-on:click="collapseAll()"><?= icon('fold'); ?><?= lang('Catalog.admin.categories.collapseAll'); ?></button>
                        </div>
                    </div>
                    <div class="card-body">
                        <p class="text-secondary small mb-3"><?= icon('info-circle'); ?> <?= lang('Catalog.admin.categories.dragHint'); ?></p>
                        <form method="post" action="<?= url_to('admin-catalog-category-place'); ?>" x-ref="place" hidden
                              hx-post="<?= url_to('admin-catalog-category-place'); ?>" hx-swap="none">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="category_id">
                            <input type="hidden" name="parent_id">
                            <input type="hidden" name="position">
                        </form>
                        <?= view('IgniterShop\Catalog\Views\Admin\categories\_branch', ['nodes' => $tree, 'parentId' => null]); ?>
                        <p class="text-secondary mb-0" x-ref="noMatch" hidden><?= lang('Catalog.admin.categories.noMatch'); ?></p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
