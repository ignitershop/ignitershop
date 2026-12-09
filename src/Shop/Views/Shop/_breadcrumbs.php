<?php

/**
 * The path to the page, above its heading. The last item is the page
 * itself and is not a link.
 *
 * @var IgniterShop\Shop\ViewModels\Breadcrumbs $breadcrumbs
 */
$last = count($breadcrumbs->items) - 1;
?>
<nav aria-label="<?= esc(lang('Shop.breadcrumbs.label'), 'attr'); ?>" class="text-xs caps text-accent-ink">
    <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
        <?php foreach ($breadcrumbs->items as $index => $item): ?>
            <li class="flex items-center gap-2">
                <?php if ($index > 0): ?>
                    <span aria-hidden="true" class="text-line">/</span>
                <?php endif; ?>
                <?php if ($index === $last): ?>
                    <span aria-current="page" class="text-ink-muted"><?= esc($item['name']); ?></span>
                <?php else: ?>
                    <a href="<?= esc($item['url'], 'attr'); ?>" class="hover:text-ink hover:underline underline-offset-4"><?= esc($item['name']); ?></a>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
