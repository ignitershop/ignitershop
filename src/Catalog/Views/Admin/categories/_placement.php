<?php

/**
 * One level of the placement tree in the category form: the other
 * categories as fixed rows, and the edited one as the only row that can be
 * dragged (categoryPlacement in public/assets/js/category-tree.js). Every
 * category has a list below it, so the edited one can be dropped there.
 *
 * @var list<array<string, mixed>> $nodes    {id, name, children} or {current: true}
 * @var int|null                   $parentId
 * @var string                     $label    name of the edited category
 */
$parent = $parentId === null ? 'null' : (string) $parentId;
?>
<ul class="category-list" x-sort="place($position, <?= $parent; ?>)" x-sort:group="placement" x-sort:config="sortOptions">
    <?php foreach ($nodes as $node): ?>
        <?php if (isset($node['current'])): ?>
            <li class="category-node is-current" x-sort:item="0">
                <div class="category-row">
                    <span class="category-handle" x-sort:handle title="<?= esc(lang('Catalog.admin.categories.drag'), 'attr'); ?>" aria-hidden="true"><?= icon('grip-vertical'); ?></span>
                    <span class="category-name"><?= esc($label); ?></span>
                </div>
            </li>
        <?php else: ?>
            <li class="category-node">
                <div class="category-row">
                    <span class="category-name"><?= esc($node['name']); ?></span>
                </div>
                <div class="category-children">
                    <?= view('IgniterShop\Catalog\Views\Admin\categories\_placement', ['nodes' => $node['children'], 'parentId' => $node['id'], 'label' => $label], ['saveData' => false]); ?>
                </div>
            </li>
        <?php endif; ?>
    <?php endforeach; ?>
</ul>
