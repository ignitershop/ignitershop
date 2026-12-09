<?php
/**
 * Answer to an htmx "add to cart" from a product page or a product card.
 * The new CSRF token goes to every form on the page out of band, so the
 * other cards can still add after this one.
 *
 * @var string|null           $message
 * @var array<string, string> $errors
 */
?>
<div id="cart-add-result">
    <?= $this->include('IgniterShop\Cart\Views\Shop\_messages'); ?>

    <?php if ($message !== null) : ?>
        <p class="mt-2 text-sm">
            <a href="<?= esc(url_to('cart')); ?>" class="font-medium underline underline-offset-2"><?= esc(lang('Cart.viewCart')); ?></a>
        </p>
    <?php endif; ?>
</div>
<input type="hidden" name="<?= esc(csrf_token(), 'attr'); ?>" value="<?= esc(csrf_hash(), 'attr'); ?>" hx-swap-oob="outerHTML:input[name='<?= esc(csrf_token(), 'attr'); ?>']">
