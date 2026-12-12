<?php

/**
 * Coupon code form of the cart: apply a code, or remove the applied one.
 * Part of the cart partial, so htmx swaps the whole cart with its totals.
 *
 * @var \IgniterShop\Cart\Data\CartTotals $totals
 * @var array<string, string>         $errors
 */
$applied = $totals->appliedCouponCode();
$htmx    = static fn (string $url): string => 'hx-post="' . esc($url, 'attr') . '" hx-target="#cart" hx-swap="outerHTML show:none focus-scroll:false"';
?>
<div data-coupon>
    <?php if ($applied !== null) : ?>
        <form action="<?= esc(url_to('cart-coupon-remove'), 'attr'); ?>" method="post" <?= $htmx(url_to('cart-coupon-remove')); ?> class="flex items-center justify-between gap-3 rounded-card border-2 border-dashed border-accent px-4 py-3 text-sm">
            <?= csrf_field(); ?>
            <span class="font-medium"><?= esc(lang('Cart.coupon.active', [$applied])); ?></span>
            <button type="submit" class="link-caps text-xs" aria-label="<?= esc(lang('Cart.coupon.removeCode', [$applied]), 'attr'); ?>"><?= esc(lang('Cart.coupon.remove')); ?></button>
        </form>
    <?php else : ?>
        <form action="<?= esc(url_to('cart-coupon'), 'attr'); ?>" method="post" <?= $htmx(url_to('cart-coupon')); ?> novalidate>
            <?= csrf_field(); ?>
            <label for="cart-coupon-code" class="sr-only"><?= esc(lang('Cart.coupon.label')); ?></label>
            <div class="flex items-center gap-2 rounded-card border-2 border-dashed border-line bg-surface/60 px-3 py-1.5 focus-within:border-control">
                <input type="text" id="cart-coupon-code" name="coupon_code" maxlength="64" autocomplete="off" autocapitalize="characters" spellcheck="false"
                       placeholder="<?= esc(lang('Cart.coupon.label'), 'attr'); ?>"
                       class="w-full bg-transparent py-1 text-sm uppercase placeholder:normal-case focus:outline-none"
                       <?= isset($errors['coupon_code']) ? 'aria-invalid="true" aria-describedby="cart-coupon-error"' : ''; ?>>
                <button type="submit" class="shrink-0 px-1 text-sm font-bold hover:text-accent-ink"><?= esc(lang('Cart.coupon.apply')); ?></button>
            </div>
            <?php if (isset($errors['coupon_code'])) : ?>
                <p id="cart-coupon-error" class="field-error"><?= esc($errors['coupon_code']); ?></p>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>
