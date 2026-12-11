<?php
/**
 * The heart that saves a product to the wishlist or removes it. A plain
 * form (works without JavaScript); htmx swaps the form with the answer.
 * On a card it is an icon in the corner, on the product page a button
 * with text, on the wishlist page a "Remove" button.
 *
 * @var int         $productId
 * @var int|null    $variantId the variant looked at, saved with the product
 * @var string      $name      the product's name, for the label
 * @var bool        $saved
 * @var string      $context   card, page or list
 * @var bool        $available whether the visitor may keep a list (else a sign-in link)
 * @var string|null $message   after a change, read by screen readers
 * @var string|null $error
 * @var bool        $refresh   whether to refresh the CSRF fields of the page (htmx answers)
 */
$label = $name === ''
    ? lang($saved ? 'Wishlist.button.remove' : 'Wishlist.button.add')
    : lang($saved ? 'Wishlist.button.removeNamed' : 'Wishlist.button.addNamed', [$name]);
$text = lang($saved ? 'Wishlist.button.saved' : 'Wishlist.button.save');
$wrap = match ($context) {
    'card'  => 'absolute right-3 top-3 z-10',
    'list'  => 'shrink-0',
    default => '',
};
$button = match ($context) {
    'card'  => 'inline-flex size-10 items-center justify-center rounded-full border-2 border-line bg-surface text-ink transition-colors hover:border-control hover:text-accent-ink',
    'list'  => 'btn btn-secondary btn-sm',
    default => 'btn btn-secondary',
};
$heart = '<svg class="size-5' . ($saved ? ' text-accent-ink' : '') . '" viewBox="0 0 24 24" fill="' . ($saved ? 'currentColor' : 'none') . '" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    . '<path d="M19.5 12.572l-7.5 7.428l-7.5 -7.428a5 5 0 1 1 7.5 -6.566a5 5 0 1 1 7.5 6.572"/></svg>';
?>
<?php if (! $available): ?>
    <div class="<?= esc($wrap, 'attr'); ?>" data-wishlist-toggle>
        <a href="<?= esc(url_to('login'), 'attr'); ?>" class="<?= esc($button, 'attr'); ?>" aria-label="<?= esc(lang('Wishlist.button.signIn'), 'attr'); ?>">
            <?= $heart; ?>
            <?php if ($context !== 'card'): ?><span><?= esc($text); ?></span><?php endif; ?>
        </a>
    </div>
<?php else: ?>
    <form method="post" action="<?= esc(url_to('wishlist-toggle'), 'attr'); ?>" class="<?= esc($wrap, 'attr'); ?>" data-wishlist-toggle
          hx-post="<?= esc(url_to('wishlist-toggle'), 'attr'); ?>" hx-target="this" hx-swap="outerHTML">
        <?= csrf_field(); ?>
        <input type="hidden" name="product_id" value="<?= esc((string) $productId, 'attr'); ?>">
        <?php if ($variantId !== null): ?>
            <input type="hidden" name="variant_id" value="<?= esc((string) $variantId, 'attr'); ?>">
        <?php endif; ?>
        <input type="hidden" name="context" value="<?= esc($context, 'attr'); ?>">
        <button type="submit" class="<?= esc($button, 'attr'); ?>" aria-pressed="<?= $saved ? 'true' : 'false'; ?>" aria-label="<?= esc($label, 'attr'); ?>" title="<?= esc($label, 'attr'); ?>">
            <?= $heart; ?>
            <?php if ($context === 'list'): ?>
                <span class="max-sm:sr-only"><?= esc(lang('Wishlist.button.remove')); ?></span>
            <?php elseif ($context !== 'card'): ?>
                <span><?= esc($text); ?></span>
            <?php endif; ?>
        </button>
        <span class="sr-only" aria-live="polite"><?= esc((string) $message); ?></span>
        <?php if ($error !== null): ?>
            <span class="mt-1 block rounded bg-canvas px-2 py-1 text-sm text-danger" data-wishlist-error><?= esc($error); ?></span>
        <?php endif; ?>
    </form>
<?php endif; ?>
<?php if ($refresh): ?>
    <input type="hidden" name="<?= esc(csrf_token(), 'attr'); ?>" value="<?= esc(csrf_hash(), 'attr'); ?>" hx-swap-oob="outerHTML:input[name='<?= esc(csrf_token(), 'attr'); ?>']">
<?php endif; ?>
