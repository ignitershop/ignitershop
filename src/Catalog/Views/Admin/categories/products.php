<?php

/**
 * The recommended order of a category's products: drag to change it, saved
 * at once (categoryProducts in public/assets/js/category-tree.js).
 *
 * @var IgniterShop\Catalog\Entities\Category                                    $category
 * @var string                                                               $name
 * @var list<array{id: int, name: string, status: string, isActive: bool}> $items
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= esc(lang('Catalog.admin.categories.productsTitle', [$name])); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-catalog-categories'); ?>"><?= lang('Catalog.admin.categories.title'); ?></a></div>
                <h2 class="page-title"><?= esc(lang('Catalog.admin.categories.productsTitle', [$name])); ?></h2>
            </div>
            <div class="col-auto ms-auto btn-list">
                <a href="<?= url_to('admin-catalog-products') . '?category=' . $category->id; ?>" class="btn"><?= icon('list'); ?><?= lang('Catalog.admin.categories.productList'); ?></a>
                <a href="<?= url_to('admin-catalog-category-edit', $category->id); ?>" class="btn"><?= icon('pencil'); ?><?= lang('Catalog.admin.edit'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card" x-data="categoryProducts">
            <?php if ($items === []): ?>
                <div class="empty">
                    <div class="empty-icon"><?= icon('package'); ?></div>
                    <p class="empty-title"><?= lang('Catalog.admin.categories.noProducts'); ?></p>
                    <p class="empty-subtitle text-secondary"><?= lang('Catalog.admin.categories.noProductsHint'); ?></p>
                </div>
            <?php else: ?>
                <div class="card-body">
                    <p class="text-secondary small mb-3"><?= icon('info-circle'); ?> <?= lang('Catalog.admin.categories.productsHint'); ?></p>
                    <form method="post" action="<?= url_to('admin-catalog-category-products-order', $category->id); ?>" x-ref="form" hidden
                          hx-post="<?= url_to('admin-catalog-category-products-order', $category->id); ?>" hx-swap="none">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="order" x-ref="order">
                    </form>
                    <ol class="category-list category-products" x-sort="save()" x-sort:config="sortOptions">
                        <?php foreach ($items as $index => $item): ?>
                            <li class="category-node" x-sort:item="<?= $item['id']; ?>" data-product-id="<?= $item['id']; ?>">
                                <div class="category-row">
                                    <span class="category-handle" x-sort:handle aria-hidden="true"><?= icon('grip-vertical'); ?></span>
                                    <span class="text-secondary small category-products-rank"><?= $index + 1; ?>.</span>
                                    <a href="<?= url_to('admin-catalog-product-edit', $item['id']); ?>" class="category-name"><?= esc($item['name']); ?></a>
                                    <span class="badge ms-auto<?= $item['isActive'] ? '' : ' bg-secondary-lt'; ?>"><?= esc($item['status']); ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
