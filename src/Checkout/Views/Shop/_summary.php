<?php

/**
 * Totals of the order summary. Swapped out of band when the shipping or
 * payment choice changes.
 *
 * @var \IgniterShop\Cart\Data\CartTotals $totals
 * @var bool                          $oob    whether this is an out-of-band swap
 * @var string|null                   $id     the element id, `checkout-totals` unless the same totals are shown twice
 */
?>
<dl id="<?= esc($id ?? 'checkout-totals', 'attr'); ?>" class="mt-4 space-y-2 border-t-2 border-line pt-4 text-sm"<?= ($oob ?? false) ? ' hx-swap-oob="true"' : ''; ?>>
    <div class="flex justify-between"><dt><?= esc(lang('Checkout.subtotal')); ?></dt><dd><?= esc(format_money($totals->subtotalGross)); ?></dd></div>
    <?php if ($totals->shipping !== null) : ?>
        <div class="flex justify-between"><dt><?= esc(lang('Checkout.shipping')); ?></dt><dd><?= esc($totals->shippingGross > 0 ? format_money($totals->shippingGross) : lang('Checkout.free')); ?></dd></div>
    <?php endif; ?>
    <?php if ($totals->paymentFeeGross > 0) : ?>
        <div class="flex justify-between"><dt><?= esc(lang('Checkout.paymentFee')); ?></dt><dd><?= esc(format_money($totals->paymentFeeGross)); ?></dd></div>
    <?php endif; ?>
    <?php foreach ($totals->discounts as $discount) : ?>
        <div class="flex justify-between font-bold text-accent-ink" data-discount><dt><?= esc($discount['name']); ?></dt><dd><?= esc($discount['gross'] > 0 ? '−' . format_money($discount['gross']) : lang('Cart.coupon.freeShipping')); ?></dd></div>
    <?php endforeach; ?>
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 pt-2"><dt class="font-display text-2xl leading-tight"><?= esc(lang('Checkout.total')); ?></dt><dd class="font-display text-4xl whitespace-nowrap tabular-nums"><?= esc(format_money($totals->totalGross)); ?></dd></div>
</dl>
