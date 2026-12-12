<?php

/**
 * The text of the screen reader live region (#cart-status, a div on the cart
 * and checkout pages outside the swapped part), swapped in out of band after a
 * change of shipping or payment. Empty when nothing was chosen, which clears
 * a stale announcement.
 *
 * @var \IgniterShop\Cart\Data\CartTotals|null $totals
 * @var string|null                            $announce 'shipping' or 'payment'
 */
$chosen = match ($announce ?? null) {
    'shipping' => $totals?->shipping,
    'payment'  => $totals?->payment,
    default    => null,
};
$text = $chosen === null || $totals === null
    ? ''
    : lang($announce === 'shipping' ? 'Cart.announceShipping' : 'Cart.announcePayment', [$chosen->name, format_money($totals->totalGross)]);
?>
<div id="cart-status" hx-swap-oob="innerHTML"><?= esc($text); ?></div>
