<?php
/**
 * The menu of small screens (IgniterShop\Shop\Views\Shop\_header): a sheet over
 * the whole screen with the logo, a search field, the shop entries as large
 * rows (subcategories as chips), the other entries as chips and the
 * account links as a list at the bottom, near the thumb. It is opened and
 * closed by the pill button (icon and the word "Menu") at the bottom in the middle (siteHeader); the page
 * behind does not scroll while it is open.
 *
 * @var string                                    $shopName
 * @var string|null                               $logoUrl
 * @var int                                       $logoWidth
 * @var int                                       $logoHeight
 * @var list<IgniterShop\Shop\ViewModels\MenuItem>    $menu
 * @var bool                                      $loggedIn
 * @var string|null                               $userName
 * @var bool                                      $canAdmin
 * @var list<array{label: string, url: string}>   $accountLinks
 * @var list<array{locale: string, code: string, name: string, url: string, current: bool}> $languages
 */
$row     = 'flex items-center justify-between gap-3 px-4 py-3.5 transition-colors hover:bg-surface-muted';
$chevron = '<svg class="size-4 shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6l-6 6"/></svg>';
$wishlistUrl = route_to('wishlist');
$ariaOf      = static fn (bool $current, bool $active): string => $current ? ' aria-current="page"' : ($active ? ' aria-current="true"' : '');
$isRight     = static fn (IgniterShop\Shop\ViewModels\MenuItem $item): bool => $item->side === IgniterShop\Shop\ViewModels\MenuItem::RIGHT;
$mainItems   = array_values(array_filter($menu, static fn ($item): bool => ! $isRight($item)));
$moreItems   = array_values(array_filter($menu, $isRight));

// Without any left entry the right ones are the main list
if ($mainItems === []) {
    [$mainItems, $moreItems] = [$moreItems, []];
}
?>
<div id="site-menu" class="menu-sheet fixed inset-0 hidden flex-col overflow-y-auto overscroll-contain bg-canvas group-data-[menu=open]:flex lg:group-data-[menu=open]:hidden"
     role="dialog" aria-modal="true" aria-label="<?= esc(lang('Shop.nav.menu'), 'attr'); ?>">
    <div class="container-shop flex justify-center pt-4 pb-3">
        <a href="<?= esc(url_to('home')); ?>" class="inline-flex font-display text-2xl tracking-[0.08em] uppercase">
            <?php if ($logoUrl !== null): ?>
                <img src="<?= esc($logoUrl, 'attr'); ?>" alt="<?= esc($shopName, 'attr'); ?>" width="<?= esc((string) $logoWidth, 'attr'); ?>" height="<?= esc((string) $logoHeight, 'attr'); ?>" class="h-14 w-auto">
            <?php else: ?>
                <?= esc($shopName); ?>
            <?php endif; ?>
        </a>
    </div>

    <form method="get" action="<?= esc(url_to('search')); ?>" role="search" class="container-shop">
        <label for="menu-search" class="sr-only"><?= esc(lang('Shop.search.label')); ?></label>
        <div class="flex items-center rounded-full border-2 border-line bg-surface focus-within:border-control">
            <svg class="ml-4 size-5 shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
            <input type="search" id="menu-search" name="q" maxlength="100" autocomplete="off" enterkeyhint="search"
                   placeholder="<?= esc(lang('Shop.search.placeholder'), 'attr'); ?>"
                   class="min-w-0 flex-1 bg-transparent px-3 py-3 text-base placeholder:text-ink-muted focus:outline-none focus-visible:outline-none">
        </div>
    </form>

    <nav class="container-shop flex-1 pt-4 pb-6" aria-label="<?= esc(lang('Shop.nav.label'), 'attr'); ?>">
        <?php // The shop entries (left side) as large rows; the others (right side) as chips below ?>
        <ul>
            <?php foreach ($mainItems as $item): ?>
                <li class="menu-sheet-item border-b-2 border-line">
                    <?php if ($item->url !== null): ?>
                        <a href="<?= esc($item->url); ?>" class="group/row flex items-center justify-between gap-4 py-4 font-display text-[1.75rem] leading-none tracking-[0.04em] uppercase transition-colors hover:text-accent-ink<?= $item->active || $item->current ? ' text-accent-ink' : ''; ?>"<?= $ariaOf($item->current, $item->active); ?>>
                            <span><?= esc($item->label); ?></span>
                            <span aria-hidden="true" class="font-sans text-xl transition-transform group-hover/row:translate-x-1">→</span>
                        </a>
                    <?php else: ?>
                        <span class="block py-4 font-display text-[1.75rem] leading-none tracking-[0.04em] uppercase"><?= esc($item->label); ?></span>
                    <?php endif; ?>
                    <?php if ($item->children !== []): ?>
                        <ul class="-mt-1 flex flex-wrap gap-2 pb-4">
                            <?php foreach ($item->children as $child): ?>
                                <li>
                                    <a href="<?= esc($child['url']); ?>" class="inline-flex rounded-full border-2 border-line bg-surface px-3.5 py-1.5 text-sm transition-colors hover:border-control<?= $child['current'] || ($child['active'] ?? false) ? ' border-control font-bold' : ''; ?>"<?= $ariaOf($child['current'], $child['active'] ?? false); ?>><?= esc($child['label']); ?></a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($moreItems !== []): ?>
            <ul class="mt-5 flex flex-wrap gap-2">
                <?php foreach ($moreItems as $item): ?>
                    <?php if ($item->url !== null): ?>
                        <li class="menu-sheet-item"><a href="<?= esc($item->url); ?>" class="inline-flex rounded-full border-2 border-line px-4 py-2 text-sm caps transition-colors hover:border-control<?= $item->active || $item->current ? ' border-control text-accent-ink' : ''; ?>"<?= $ariaOf($item->current, $item->active); ?>><?= esc($item->label); ?></a></li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </nav>

    <?php // At the bottom near the thumb; pb-28 keeps the last row clear of the round button ?>
    <nav class="container-shop pb-28" aria-label="<?= esc(lang('Shop.nav.account'), 'attr'); ?>">
        <div class="overflow-hidden rounded-card border-2 border-line bg-surface">
            <?php if ($loggedIn && $userName !== null): ?>
                <p class="flex items-center gap-2 border-b-2 border-line px-4 py-3 text-sm text-ink-muted">
                    <?= icon('user-circle', 'size-5 shrink-0'); ?><span class="truncate"><?= esc($userName); ?></span>
                </p>
            <?php endif; ?>
            <ul class="divide-y-2 divide-line">
                <?php if ($loggedIn): ?>
                    <?php foreach ($accountLinks as $link): ?>
                        <li><a href="<?= esc($link['url']); ?>" class="<?= $row; ?>"><span class="font-bold"><?= esc($link['label']); ?></span><?= $chevron; ?></a></li>
                    <?php endforeach; ?>
                    <?php if ($canAdmin): ?>
                        <li><a href="<?= esc(url_to('admin-dashboard')); ?>" class="<?= $row; ?>"><span class="font-bold"><?= esc(lang('Shop.nav.admin')); ?></span><?= $chevron; ?></a></li>
                    <?php endif; ?>
                    <li>
                        <form method="post" action="<?= esc(url_to('logout'), 'attr'); ?>">
                            <?= csrf_field(); ?>
                            <button type="submit" class="<?= $row; ?> w-full cursor-pointer text-left text-ink-muted"><span><?= esc(lang('Shop.nav.logout')); ?></span><?= icon('logout', 'size-5 shrink-0'); ?></button>
                        </form>
                    </li>
                <?php else: ?>
                    <li><a href="<?= esc(url_to('login')); ?>" class="<?= $row; ?>"><span class="flex items-center gap-2 font-bold"><?= icon('user-circle', 'size-5 shrink-0'); ?><?= esc(lang('Shop.nav.login')); ?></span><?= $chevron; ?></a></li>
                    <?php if (is_string($wishlistUrl)): ?>
                        <li><a href="<?= esc(url_to('wishlist')); ?>" class="<?= $row; ?>"><span class="flex items-center gap-2 font-bold"><?= icon('heart', 'size-5 shrink-0'); ?><?= esc(lang('Shop.nav.wishlist')); ?></span><?= $chevron; ?></a></li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>
            <?= $this->setVar('languages', $languages)->setVar('class', 'mt-6 justify-center')->include('IgniterShop\Shop\Views\Shop\_languages'); ?>
        </div>
    </nav>
</div>

<?php // The menu button of small screens, a pill with the icon and the word at the bottom in the middle, within reach of either thumb; storefront.css sets its bottom offset (lifted above the consent banner) and slides it away while the page scrolls down (the header's data-menu-button-state), the utility here is the fallback ?>
<button type="button" data-menu-button class="fixed bottom-[calc(1rem+env(safe-area-inset-bottom))] left-1/2 inline-flex h-12 -translate-x-1/2 items-center justify-center gap-2 rounded-full bg-ink pr-5 pl-4 text-sm font-semibold text-canvas shadow-[0_10px_24px_-8px_rgb(0_0_0/0.45)] transition-transform active:scale-95 active:-translate-x-1/2 lg:hidden"
        x-ref="menuButton" x-on:click="toggle" x-on:focusin="showButton" x-bind:aria-expanded="expanded" aria-expanded="false" aria-controls="site-menu">
    <span class="relative size-6 shrink-0" aria-hidden="true">
        <svg class="absolute inset-0 size-6 transition duration-200 group-data-[menu=open]:scale-50 group-data-[menu=open]:rotate-90 group-data-[menu=open]:opacity-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        <svg class="absolute inset-0 size-6 scale-50 -rotate-90 opacity-0 transition duration-200 group-data-[menu=open]:scale-100 group-data-[menu=open]:rotate-0 group-data-[menu=open]:opacity-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5.5 5.5l13 13M18.5 5.5l-13 13"/></svg>
    </span>
    <span><?= esc(lang('Shop.nav.menu')); ?></span>
</button>
