<?php

/**
 * One level of the category tree: an x-sort list of the children of
 * $parentId (null for the top level), each with its own list below it,
 * empty or not, so a category can be dropped into any other.
 *
 * @var list<array{id: int, name: string, slug: string, isActive: bool, productCount: int, children: list<mixed>}> $nodes
 * @var int|null                                                                                                    $parentId
 */
$parent = $parentId === null ? 'null' : (string) $parentId;
?>
<ul class="category-list" x-sort="move($item, $position, <?= $parent; ?>)" x-sort:group="categories" x-sort:config="sortOptions">
    <?php foreach ($nodes as $node): ?>
        <?php $id = $node['id']; ?>
        <li class="category-node" x-sort:item="<?= $id; ?>" data-category-id="<?= $id; ?>" data-category-name="<?= esc($node['name'], 'attr'); ?>">
            <div class="category-row">
                <span class="category-handle" x-sort:handle title="<?= esc(lang('Catalog.admin.categories.drag'), 'attr'); ?>" aria-hidden="true"><?= icon('grip-vertical'); ?></span>
                <button type="button" class="btn btn-ghost-secondary btn-icon btn-sm category-toggle" x-on:click="toggle(<?= $id; ?>)"
                        x-bind:aria-expanded="isOpen(<?= $id; ?>)" aria-label="<?= esc(lang('Catalog.admin.categories.toggle'), 'attr'); ?>">
                    <?= icon('chevron-right'); ?>
                </button>
                <a href="<?= url_to('admin-catalog-category-edit', $id); ?>" class="category-name"><?= esc($node['name']); ?></a>
                <span class="category-slug text-secondary d-none d-md-inline">/<?= esc($node['slug']); ?></span>
                <a href="<?= url_to('admin-catalog-products') . '?category=' . $id; ?>" class="badge bg-secondary-lt ms-auto text-reset"
                   title="<?= esc(lang('Catalog.admin.categories.showProducts'), 'attr'); ?>"><?= icon('package'); ?><?= $node['productCount']; ?></a>
                <form method="post" action="<?= url_to('admin-catalog-category-active', $id); ?>" class="category-active"
                      hx-post="<?= url_to('admin-catalog-category-active', $id); ?>" hx-trigger="change" hx-swap="none">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="is_active" value="0">
                    <label class="form-check form-switch m-0" title="<?= esc(lang('Catalog.admin.categories.visible'), 'attr'); ?>">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1"<?= $node['isActive'] ? ' checked' : ''; ?>
                               aria-label="<?= esc(lang('Catalog.admin.categories.visible') . ': ' . $node['name'], 'attr'); ?>">
                    </label>
                    <noscript><button type="submit" class="btn btn-sm"><?= lang('Catalog.admin.save'); ?></button></noscript>
                </form>
                <a href="<?= url_to('admin-catalog-category-products', $id); ?>" class="btn btn-ghost-secondary btn-icon btn-sm"
                   title="<?= esc(lang('Catalog.admin.categories.orderProducts'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.categories.orderProducts') . ': ' . $node['name'], 'attr'); ?>"><?= icon('arrows-sort'); ?></a>
                <a href="<?= url_to('admin-catalog-category-new') . '?parent_id=' . $id; ?>" class="btn btn-ghost-secondary btn-icon btn-sm"
                   title="<?= esc(lang('Catalog.admin.categories.addChild'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.categories.addChild') . ': ' . $node['name'], 'attr'); ?>"><?= icon('plus'); ?></a>
                <a href="<?= url_to('admin-catalog-category-edit', $id); ?>" class="btn btn-ghost-secondary btn-icon btn-sm"
                   title="<?= esc(lang('Catalog.admin.edit'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.edit') . ': ' . $node['name'], 'attr'); ?>"><?= icon('pencil'); ?></a>
            </div>
            <div class="category-children" x-show="isOpen(<?= $id; ?>)">
                <?= view('IgniterShop\Catalog\Views\Admin\categories\_branch', ['nodes' => $node['children'], 'parentId' => $id]); ?>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
