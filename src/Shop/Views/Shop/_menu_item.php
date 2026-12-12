<?php
/**
 * One entry of the header menu (IgniterShop\Shop\Views\Shop\_header): a link,
 * and with children an arrow that opens them in a panel on large screens
 * (navItem, public/assets/js/shop-ui.js) or lists them below in the
 * mobile menu. An entry without a link is a button opening the panel.
 *
 * @var IgniterShop\Shop\ViewModels\MenuItem $item
 * @var int|string                       $index
 * @var string                           $navLink
 * @var bool                             $mobileOnly an entry of the right side, listed in the mobile menu only
 */
$panelId  = 'site-nav-' . $index;
$hasPanel = $item->children !== [];
$ariaOf   = static fn (bool $current, bool $active): string => $current ? ' aria-current="page"' : ($active ? ' aria-current="true"' : '');
?>
<li class="group/navitem relative<?= $mobileOnly ? ' lg:hidden' : ''; ?>" x-data="navItem" x-bind:data-open="openState"
    x-on:mouseenter="hover(true)" x-on:mouseleave="hover(false)" x-on:click.outside="close()" x-on:keydown.escape.stop="close(true)">
    <div class="flex items-center gap-1">
        <?php if ($item->url !== null): ?>
            <a href="<?= esc($item->url); ?>"
               class="<?= $navLink; ?> flex-1 <?= $item->active || $item->current ? 'lg:border-b-[3px] lg:border-sticker' : ''; ?>"<?= $ariaOf($item->current, $item->active); ?>><?= esc($item->label); ?></a>
        <?php else: ?>
            <span class="<?= $navLink; ?> flex-1 lg:hidden"><?= esc($item->label); ?></span>
        <?php endif; ?>
        <?php if ($hasPanel): ?>
            <button type="button" class="hidden items-center justify-center gap-1 rounded-control hover:text-accent-ink lg:inline-flex <?= $item->url === null ? 'caps py-1 text-sm whitespace-nowrap' : 'size-6'; ?>" x-ref="toggle"
                    x-on:click="toggle()" x-bind:aria-expanded="expanded" aria-controls="<?= esc($panelId, 'attr'); ?>"
                    <?= $item->url === null ? '' : 'aria-label="' . esc(lang('Shop.nav.submenu', [$item->label]), 'attr') . '"'; ?>>
                <?= $item->url === null ? esc($item->label) : ''; ?>
                <svg class="size-4 transition-transform group-data-[open=true]/navitem:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6l6 -6"/></svg>
            </button>
        <?php endif; ?>
    </div>
    <?php if ($hasPanel): ?>
        <?php // Below the parent in the mobile menu; a panel on large screens ?>
        <ul id="<?= esc($panelId, 'attr'); ?>"
            class="ml-3 border-l-2 border-line pl-2 lg:absolute lg:top-full lg:left-0 lg:z-50 lg:mt-3 lg:ml-0 lg:hidden lg:min-w-56 lg:rounded-card lg:border-2 lg:bg-surface lg:p-2 lg:shadow-[4px_4px_0_var(--color-offset)] lg:group-data-[open=true]/navitem:block lg:before:absolute lg:before:inset-x-0 lg:before:-top-3.5 lg:before:h-3.5 lg:before:content-['']">
            <?php foreach ($item->children as $child): ?>
                <li>
                    <a href="<?= esc($child['url']); ?>" class="block rounded-control px-3 py-2 transition-colors hover:bg-surface-muted <?= $child['current'] || ($child['active'] ?? false) ? 'font-bold' : ''; ?>"<?= $ariaOf($child['current'], $child['active'] ?? false); ?>><?= esc($child['label']); ?></a>
                </li>
            <?php endforeach; ?>
            <?php if ($item->allLabel !== null && $item->url !== null): ?>
                <li class="hidden lg:mt-1 lg:block lg:border-t-2 lg:border-line lg:pt-1">
                    <a href="<?= esc($item->url); ?>" class="block rounded-control px-3 py-2 font-bold transition-colors hover:bg-surface-muted"><?= esc($item->allLabel); ?></a>
                </li>
            <?php endif; ?>
        </ul>
    <?php endif; ?>
</li>
