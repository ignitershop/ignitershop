<?php

/**
 * Coupon code block of the order summary. It sits inside the checkout
 * form, so its fields and buttons belong to the two small forms after it
 * (form="…"), never to the order itself. htmx swaps it after apply or
 * remove, with the totals out of band.
 *
 * @var \IgniterShop\Cart\Data\CartTotals $totals
 * @var string|null                   $couponMessage
 * @var string|null                   $couponError
 */
$applied = $totals->appliedCouponCode();
?>
<div id="checkout-coupon" class="mt-4 border-t border-stone-200 pt-4 text-sm" data-coupon>
    <?php if ($applied !== null) : ?>
        <div class="flex items-center justify-between gap-3">
            <span class="font-medium"><?= esc(lang('Cart.coupon.active', [$applied])); ?></span>
            <button type="submit" form="checkout-coupon-remove-form" class="underline underline-offset-2" aria-label="<?= esc(lang('Cart.coupon.removeCode', [$applied]), 'attr'); ?>"><?= esc(lang('Cart.coupon.remove')); ?></button>
        </div>
    <?php else : ?>
        <label for="checkout-coupon-code" class="block font-medium"><?= esc(lang('Cart.coupon.label')); ?></label>
        <div class="mt-1 flex gap-2">
            <input type="text" id="checkout-coupon-code" name="coupon_code" form="checkout-coupon-form" maxlength="64" autocomplete="off" autocapitalize="characters" spellcheck="false"
                   placeholder="<?= esc(lang('Cart.coupon.placeholder'), 'attr'); ?>"
                   class="w-full rounded-md border border-stone-300 px-3 py-1.5 uppercase"
                   <?= ($couponError ?? null) !== null ? 'aria-invalid="true" aria-describedby="checkout-coupon-error"' : ''; ?>>
            <button type="submit" form="checkout-coupon-form" class="rounded-md border border-stone-300 px-3 py-1.5 hover:bg-stone-50"><?= esc(lang('Cart.coupon.apply')); ?></button>
        </div>
    <?php endif; ?>
    <?php if (($couponError ?? null) !== null) : ?>
        <p id="checkout-coupon-error" role="alert" class="mt-1 text-red-700"><?= esc($couponError); ?></p>
    <?php elseif (($couponMessage ?? null) !== null) : ?>
        <p role="status" class="mt-1 text-green-800"><?= esc($couponMessage); ?></p>
    <?php endif; ?>
</div>
