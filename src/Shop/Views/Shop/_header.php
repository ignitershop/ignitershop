<?php
/**
 * The storefront header: the menu on the left (Settings › Menu, else the
 * top categories), the logo in the middle, menu entries set to the right,
 * the account menu and the cart on the right, and a slim row with the
 * search, opened by the magnifier, under them.
 *
 * Below the lg breakpoint the bar keeps the search, the logo in the
 * middle and the cart; everything else is in a full-screen menu opened
 * by a pill button at the bottom in the middle, within reach of the thumb
 * (siteHeader, public/assets/js/shop-ui.js), which slides away while the page
 * scrolls down. The checkout has neither the button nor the menu, and on
 * phones a slim bar instead ($checkout): a link back to the cart on the left,
 * the logo, and the seller's phone or e-mail ($helpUrl) on the right.
 *
 * @var string                                      $shopName
 * @var string|null                                 $logoUrl
 * @var int                                         $logoWidth
 * @var int                                         $logoHeight
 * @var list<IgniterShop\Shop\ViewModels\MenuItem>   $menu      every menu entry; on large screens only those on the left
 * @var list<IgniterShop\Shop\ViewModels\MenuItem>   $rightMenu entries right of the logo on large screens
 * @var int                                         $cartCount
 * @var bool                                        $checkout whether the checkout is being shown (no menu button, a slim bar on phones); optional, false when not set
 * @var string|null                                 $helpUrl  tel: or mailto: link of the help contact in the checkout; optional, null when not set
 * @var bool                                        $loggedIn
 * @var string|null                                 $userName
 * @var bool                                        $canAdmin whether the user is staff; the admin link is already among $accountLinks
 * @var list<array{label: string, url: string}> $accountLinks the account pages for a signed-in customer
 * @var list<array{locale: string, code: string, name: string, url: string, current: bool}> $languages the language switcher (empty for one language)
 */
$checkout = $checkout ?? false;
$helpUrl  = $helpUrl ?? null;
$helpText = $helpUrl === null ? '' : (string) preg_replace('/^(tel|mailto):/', '', $helpUrl);
// In the checkout the bar of phones is slim: back to the cart, the logo, help (no search, no cart link)
$phoneSearch = $checkout ? 'hidden' : 'inline-flex lg:hidden';
$cartDisplay = $checkout ? 'hidden lg:inline-flex' : 'inline-flex';
$navLink = 'block rounded-control px-3 py-2 caps text-sm lg:text-[0.8125rem] xl:text-sm whitespace-nowrap transition-colors hover:text-accent-ink lg:px-0 lg:py-1';
$userIcon = '<svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 7a4 4 0 1 0 8 0a4 4 0 0 0 -8 0"/><path d="M6 21v-2a4 4 0 0 1 4 -4h4a4 4 0 0 1 4 4v2"/></svg>';
?>
<header class="group sticky top-0 z-40 border-b-2 border-line bg-canvas transition-shadow duration-300 data-[scrolled=true]:shadow-[0_10px_24px_-18px_rgb(75_59_46/0.55)]" x-data="siteHeader" x-bind:data-menu="menuState" x-bind:data-menu-button-state="menuButtonState" x-bind:data-scrolled="scrollState" x-bind:data-search="searchState" x-on:keydown.escape="close">
    <div class="container-shop grid grid-cols-[1fr_auto_1fr] items-center gap-x-3 py-2 transition-[padding] duration-300 group-data-[scrolled=true]:py-1.5 sm:py-3 sm:group-data-[scrolled=true]:py-2 lg:gap-x-5 xl:gap-x-8 lg:py-5 lg:group-data-[scrolled=true]:py-2.5">
        <?php // Small screens: the search on the left balances the cart on the right ?>
        <a href="<?= esc(url_to('search')); ?>" class="col-start-1 row-start-1 -ml-1 <?= $phoneSearch; ?> size-10 items-center justify-center justify-self-start rounded-full transition-colors hover:bg-surface-muted group-data-[search=open]:bg-surface-muted"
           x-on:click.prevent="toggleSearch()" hx-boost="false" aria-controls="site-search" x-bind:aria-expanded="searchExpanded" title="<?= esc(lang('Shop.search.submit'), 'attr'); ?>" data-search-toggle>
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
            <span class="sr-only"><?= esc(lang('Shop.search.label')); ?></span>
        </a>

        <?php if ($checkout): ?>
            <a href="<?= esc(url_to('cart')); ?>" class="col-start-1 row-start-1 -ml-1 inline-flex h-10 items-center justify-self-start gap-1 rounded-full pr-3 pl-1 text-sm transition-colors hover:bg-surface-muted lg:hidden">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6l6 6"/></svg>
                <span><span class="sr-only"><?= esc(lang('Shop.nav.back')); ?></span><?= esc(lang('Shop.nav.cart')); ?></span>
            </a>
        <?php endif; ?>

        <?php if ($menu !== []): ?>
            <nav id="site-nav" aria-label="<?= esc(lang('Shop.nav.label')); ?>"
                 class="col-start-1 row-start-1 hidden lg:block">
                <ul class="flex flex-row flex-nowrap items-center gap-x-4 xl:gap-x-7">
                    <?php foreach ($menu as $index => $item): ?>
                        <?= $this->setVar('item', $item)->setVar('index', $index)->setVar('navLink', $navLink)->setVar('mobileOnly', $item->side === IgniterShop\Shop\ViewModels\MenuItem::RIGHT)->include('IgniterShop\Shop\Views\Shop\_menu_item'); ?>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>

        <a href="<?= esc(url_to('home')); ?>" class="col-start-2 row-start-1 inline-flex items-center justify-self-center font-display text-lg tracking-[0.06em] whitespace-nowrap uppercase sm:text-2xl sm:tracking-[0.08em] transition-[font-size] duration-300 xl:text-3xl xl:group-data-[scrolled=true]:text-2xl">
            <?php if ($logoUrl !== null): ?>
                <img src="<?= esc($logoUrl, 'attr'); ?>" alt="<?= esc($shopName, 'attr'); ?>" width="<?= esc((string) $logoWidth, 'attr'); ?>" height="<?= esc((string) $logoHeight, 'attr'); ?>" class="h-14 w-auto max-w-none shrink-0 transition-[height] duration-300 group-data-[scrolled=true]:h-11 sm:h-16 sm:group-data-[scrolled=true]:h-12 lg:h-16 lg:group-data-[scrolled=true]:h-12 xl:h-[5.25rem] xl:group-data-[scrolled=true]:h-16">
            <?php else: ?>
                <?= esc($shopName); ?>
            <?php endif; ?>
        </a>

        <div class="col-start-3 row-start-1 flex items-center justify-end gap-2 lg:gap-3 xl:gap-6">
            <?php if ($checkout && $helpUrl !== null): ?>
                <a href="<?= esc($helpUrl, 'attr'); ?>" class="inline-flex h-10 items-center rounded-full px-3 text-sm transition-colors hover:bg-surface-muted lg:hidden" title="<?= esc($helpText, 'attr'); ?>"><?= esc(lang('Shop.nav.help')); ?><span class="sr-only">: <?= esc($helpText); ?></span></a>
            <?php endif; ?>
            <?php if ($rightMenu !== []): ?>
                <nav aria-label="<?= esc(lang('Shop.nav.more')); ?>" class="hidden lg:block">
                    <ul class="flex items-center gap-3 xl:gap-6">
                        <?php foreach ($rightMenu as $index => $item): ?>
                            <?= $this->setVar('item', $item)->setVar('index', 'r' . $index)->setVar('navLink', $navLink)->setVar('mobileOnly', false)->include('IgniterShop\Shop\Views\Shop\_menu_item'); ?>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            <?php endif; ?>
            <?= $this->setVar('languages', $languages)->setVar('class', 'hidden lg:flex')->include('IgniterShop\Shop\Views\Shop\_languages'); ?>
            <nav id="site-account" aria-label="<?= esc(lang('Shop.nav.account')); ?>" class="hidden lg:block">
                <?php if ($loggedIn): ?>
                    <?php // One "Account" menu: the same navItem component as the category menu ?>
                    <div class="group/navitem relative" x-data="navItem" x-bind:data-open="openState" x-on:click.outside="close()" x-on:keydown.escape.stop="close(true)">
                        <button type="button" class="inline-flex h-9 items-center gap-0.5 rounded-full pr-1 pl-2 transition-colors hover:bg-surface-muted hover:text-accent-ink" x-ref="toggle"
                                x-on:click="toggle()" x-bind:aria-expanded="expanded" aria-expanded="false" aria-controls="site-account-menu" title="<?= esc(lang('Shop.nav.account'), 'attr'); ?>">
                            <?= $userIcon; ?><span class="sr-only"><?= esc(lang('Shop.nav.account')); ?></span>
                            <svg class="size-4 transition-transform group-data-[open=true]/navitem:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6l6 -6"/></svg>
                        </button>
                        <div id="site-account-menu" class="absolute top-full right-0 z-50 mt-3 hidden before:absolute before:inset-x-0 before:-top-3.5 before:h-3.5 before:content-[''] min-w-60 rounded-card border-2 border-line bg-surface p-2 shadow-[4px_4px_0_var(--color-offset)] group-data-[open=true]/navitem:block">
                            <?php if ($userName !== null): ?>
                                <p class="truncate border-b-2 border-line px-3 pt-1 pb-2 text-sm text-ink-muted"><?= esc($userName); ?></p>
                            <?php endif; ?>
                            <ul class="py-1">
                                <?php foreach ($accountLinks as $link): ?>
                                    <li><a href="<?= esc($link['url']); ?>" class="block rounded-control px-3 py-2 hover:bg-surface-muted"><?= esc($link['label']); ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                            <form method="post" action="<?= esc(url_to('logout'), 'attr'); ?>">
                                <?= csrf_field(); ?>
                                <button type="submit" class="block w-full cursor-pointer border-t-2 border-line px-3 pt-2 pb-1 text-left text-sm caps hover:text-accent-ink"><?= esc(lang('Shop.nav.logout')); ?></button>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="<?= esc(url_to('login')); ?>" class="inline-flex size-9 items-center justify-center rounded-full transition-colors hover:bg-surface-muted hover:text-accent-ink" title="<?= esc(lang('Shop.nav.login'), 'attr'); ?>">
                        <?= $userIcon; ?><span class="sr-only"><?= esc(lang('Shop.nav.login')); ?></span>
                    </a>
                <?php endif; ?>
            </nav>

            <a href="<?= esc(url_to('search')); ?>" class="hidden size-9 items-center lg:inline-flex justify-center rounded-full transition-colors hover:bg-surface-muted hover:text-accent-ink group-data-[search=open]:bg-surface-muted"
               x-on:click.prevent="toggleSearch()" hx-boost="false" aria-controls="site-search" x-bind:aria-expanded="searchExpanded" title="<?= esc(lang('Shop.search.submit'), 'attr'); ?>" data-search-toggle>
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
                <span class="sr-only"><?= esc(lang('Shop.search.label')); ?></span>
            </a>

            <?php if (class_exists(\IgniterShop\Wishlist\Cells\WishlistButton::class)): ?>
                <div class="hidden lg:contents"><?= view_cell('IgniterShop\Wishlist\Cells\WishlistButton::header'); ?></div>
            <?php endif; ?>

            <a href="<?= esc(url_to('cart')); ?>" class="<?= $cartDisplay; ?> shrink-0 items-center gap-1.5 rounded-[4px] border-2 border-line px-3 py-1.5 text-sm caps shadow-[3px_3px_0_var(--color-line)] transition-transform hover:-translate-px"
               aria-label="<?= esc(lang('Shop.nav.cart') . ', ' . lang('Shop.nav.cartCount', [$cartCount]), 'attr'); ?>">
                <span class="hidden sm:inline"><?= esc(lang('Shop.nav.cart')); ?></span>
                <svg class="size-5 sm:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M5 8h14l-1.2 11.1a1 1 0 0 1-1 .9H7.2a1 1 0 0 1-1-.9L5 8z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>
                </svg>
                <span><span aria-hidden="true">(</span><span id="cart-count" aria-live="polite" hx-get="<?= esc(url_to('cart-count'), 'attr'); ?>" hx-trigger="cart-updated from:body" hx-swap="innerHTML"><?= $cartCount; ?></span><span aria-hidden="true">)</span></span>
            </a>
        </div>

    </div>

    <?php if (! $checkout): ?>
        <?= view('IgniterShop\Shop\Views\Shop\_mobile_menu', compact('shopName', 'logoUrl', 'logoWidth', 'logoHeight', 'menu', 'loggedIn', 'userName', 'canAdmin', 'accountLinks', 'languages'), ['saveData' => false]); ?>
    <?php endif; ?>

    <?php // Opened by the magnifier; without JavaScript the magnifier links to the search page ?>
    <div id="site-search" class="hidden border-t-2 border-line group-data-[search=open]:block" x-on:click.outside="closeSearch($event)">
        <form method="get" action="<?= esc(url_to('search')); ?>" role="search" class="container-shop relative py-2.5 transition-[padding] duration-300 group-data-[scrolled=true]:py-1.5">
            <label for="header-search" class="sr-only"><?= esc(lang('Shop.search.label')); ?></label>
            <div class="mx-auto flex max-w-2xl items-center rounded-control border-2 border-line bg-surface focus-within:border-control">
                <svg class="ml-3 size-5 shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>
                </svg>
                <input type="search" id="header-search" name="q" maxlength="100" autocomplete="off" data-loading-quiet x-ref="search"
                       placeholder="<?= esc(lang('Shop.search.placeholder')); ?>"
                       class="min-w-0 flex-1 bg-transparent px-3 py-1.5 placeholder:text-ink-muted focus:outline-none focus-visible:outline-none"
                       hx-get="<?= esc(url_to('search-suggest')); ?>" hx-trigger="input changed delay:300ms, search"
                       hx-target="#search-suggestions" hx-swap="innerHTML" aria-controls="search-suggestions">
                <button type="submit" class="m-1 rounded-[4px] px-3 py-1 text-sm caps hover:bg-surface-muted"><?= esc(lang('Shop.search.submit')); ?></button>
            </div>
            <div id="search-suggestions" class="absolute inset-x-0 top-full z-50 mx-auto max-w-2xl" aria-live="polite"></div>
        </form>
    </div>
</header>
