<?php
/**
 * Answer to "Remove" on the wishlist page (htmx): the button becomes the
 * confirmation, and the CSRF fields of the page are refreshed.
 *
 * @var string $message
 */
?>
<p class="shrink-0 text-sm text-ink-muted" data-wishlist-removed aria-live="polite"><?= esc($message); ?></p>
<input type="hidden" name="<?= esc(csrf_token(), 'attr'); ?>" value="<?= esc(csrf_hash(), 'attr'); ?>" hx-swap-oob="outerHTML:input[name='<?= esc(csrf_token(), 'attr'); ?>']">
