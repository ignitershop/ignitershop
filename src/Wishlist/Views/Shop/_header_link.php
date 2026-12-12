<?php
/**
 * The wishlist link in the storefront header, next to the cart. The count
 * reloads itself on the `wishlist-updated` event the heart triggers. The
 * accessible name is the hidden title plus the visible count (WCAG 2.5.3).
 *
 * @var int $count
 */
?>
<a href="<?= esc(url_to('wishlist'), 'attr'); ?>" class="inline-flex shrink-0 items-center gap-1 text-sm caps transition-colors hover:text-accent-ink" data-wishlist-link>
    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M19.5 12.572l-7.5 7.428l-7.5 -7.428a5 5 0 1 1 7.5 -6.566a5 5 0 1 1 7.5 6.572"/>
    </svg>
    <span class="sr-only"><?= esc(lang('Wishlist.page.title')); ?>:</span>
    <span id="wishlist-count"
          hx-get="<?= esc(url_to('wishlist-count'), 'attr'); ?>" hx-trigger="wishlist-updated from:body" hx-swap="innerHTML"><?= $count; ?></span>
</a>
