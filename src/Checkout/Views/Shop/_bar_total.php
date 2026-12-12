<?php

/**
 * The total in the summary line of the order bar at the top of the checkout.
 * Swapped out of band with the totals when the shipping, the payment or the
 * coupon changes.
 *
 * @var \IgniterShop\Cart\Data\CartTotals $totals
 * @var bool                          $oob    whether this is an out-of-band swap
 */
?>
<span id="checkout-bar-total" class="font-display text-xl whitespace-nowrap tabular-nums" data-checkout-bar-total<?= ($oob ?? false) ? ' hx-swap-oob="true"' : ''; ?>><?= esc(format_money($totals->totalGross)); ?></span>
