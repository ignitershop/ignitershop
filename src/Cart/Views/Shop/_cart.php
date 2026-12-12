<?php

use IgniterShop\Cart\Libraries\StockPolicy;

/**
 * The cart body: the items as cards with a quantity stepper, shipping and
 * payment as cards that save on a click, and the order summary beside them.
 * Rendered inside the page and returned alone to htmx, which swaps it in
 * place (#cart); every form carries a fresh CSRF token and works as a plain
 * POST without JavaScript.
 *
 * @var \IgniterShop\Cart\Data\CartTotals|null                  $totals
 * @var array<int, \IgniterShop\Shop\ViewModels\ProductSummary> $lineCards       product id => summary (photo, link)
 * @var list<\IgniterShop\Shipping\Data\ShippingQuote>          $shippingOptions
 * @var list<\IgniterShop\Payments\Data\PaymentOption>          $paymentOptions  only those allowed with the chosen shipping
 * @var \IgniterShop\Shipping\Data\FreeShippingProgress|null   $freeShipping
 * @var string|null                                         $message
 * @var string|null                                         $announce 'shipping' or 'payment' after that choice was saved (htmx only)
 * @var array<string, string>                               $errors
 */
$htmx      = static fn (string $url): string => 'hx-post="' . esc($url, 'attr') . '" hx-target="#cart" hx-swap="outerHTML"';
$lineCards ??= [];
$step      = 'inline-flex size-9 items-center justify-center text-lg font-bold transition-colors hover:bg-surface-muted disabled:cursor-not-allowed disabled:opacity-40';
$choice    = 'choice-card flex items-start justify-between gap-4';
$heading   = 'font-sans text-xs font-bold tracking-[0.12em] text-accent-ink uppercase';
?>
<?php
// The live region sits outside #cart (see index.php), so the swap does not
// replace it; the answer to a choice updates its text out of band
$chosen = ($announce ?? null) === 'shipping' ? $totals?->shipping : (($announce ?? null) === 'payment' ? $totals?->payment : null);
?>
<?php if ($chosen !== null && $totals !== null) : ?>
    <p id="cart-status" class="sr-only" role="status" aria-live="polite" aria-atomic="true" hx-swap-oob="true"><?= esc(lang($announce === 'shipping' ? 'Cart.announceShipping' : 'Cart.announcePayment', [$chosen->name, format_money($totals->totalGross)])); ?></p>
<?php endif; ?>
<div id="cart" class="mt-6">
    <?= $this->include('IgniterShop\Cart\Views\Shop\_messages'); ?>

    <?php if ($totals === null || $totals->isEmpty()) : ?>
        <div class="panel mt-6 px-6 py-12 text-center">
            <p class="font-display text-3xl"><?= esc(lang('Cart.empty')); ?></p>
            <p class="mx-auto mt-3 max-w-md text-ink-muted"><?= esc(lang('Cart.emptyHint')); ?></p>
            <p class="mt-6"><a href="<?= esc(site_url('/')); ?>" class="btn btn-primary"><?= esc(lang('Cart.continueShopping')); ?></a></p>
        </div>
    <?php else : ?>
        <?php if ($totals->hasUnavailableLines()) : ?>
            <p role="alert" class="alert alert-warning mt-6"><?= esc(lang('Cart.unavailableTitle')); ?></p>
        <?php endif; ?>

        <div class="mt-6 grid items-start gap-10 lg:grid-cols-[1fr_24rem]">
            <div class="space-y-10">
                <section aria-labelledby="cart-items">
                    <div class="flex items-baseline justify-between gap-4">
                        <h2 id="cart-items" tabindex="-1" class="<?= $heading; ?> focus:outline-none"><?= esc(lang('Cart.summary')); ?> · <?= esc(lang('Cart.itemsCount', [count($totals->allLines())])); ?></h2>
                        <form action="<?= esc(url_to('cart-clear')); ?>" method="post" <?= $htmx(url_to('cart-clear')); ?> hx-confirm="<?= esc(lang('Cart.clearConfirm'), 'attr'); ?>">
                            <?= csrf_field(); ?>
                            <button type="submit" class="link-caps text-xs" data-cart-clear><?= esc(lang('Cart.clear')); ?></button>
                        </form>
                    </div>

                    <ul class="mt-4 space-y-3">
                        <?php foreach ($totals->allLines() as $line) : ?>
                            <?php
                            $card = $lineCards[$line->productId] ?? null;
                            $url  = $card === null ? null : url_to('shop-product', $card->slug);
                            $max  = max(1, min(StockPolicy::MAX_QUANTITY, $line->maxQuantity));
                            ?>
                            <li class="panel flex gap-4 p-3 sm:p-4<?= $line->isAvailable() ? '' : ' opacity-75'; ?>">
                                <div class="size-20 shrink-0 overflow-hidden rounded-control border-2 border-line bg-surface-muted sm:size-24">
                                    <?php if ($card?->image !== null) : ?>
                                        <img src="<?= esc($card->image->thumbnail, 'attr'); ?>" alt="" width="<?= esc((string) $card->image->thumbnailWidth, 'attr'); ?>" height="<?= esc((string) $card->image->thumbnailHeight, 'attr'); ?>" class="size-full object-cover" loading="lazy">
                                    <?php endif; ?>
                                </div>

                                <div class="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="min-w-0">
                                        <?php if ($url !== null) : ?>
                                            <a href="<?= esc($url); ?>" class="font-bold hover:underline underline-offset-4"><?= esc($line->name); ?></a>
                                        <?php else : ?>
                                            <span class="font-bold"><?= esc($line->name); ?></span>
                                        <?php endif; ?>
                                        <?php if ($line->variantLabel !== null) : ?>
                                            <span class="block text-sm text-ink-muted"><?= esc($line->variantLabel); ?></span>
                                        <?php endif; ?>
                                        <?php if ($line->personalization !== null) : ?>
                                            <span class="block whitespace-pre-line text-sm text-ink-muted" data-cart-personalization><?= esc($line->personalization); ?></span>
                                        <?php endif; ?>
                                        <?php if ($line->availabilityNote() !== null) : ?>
                                            <span class="block text-sm text-ink-muted" data-cart-made-to-order><?= esc((string) $line->availabilityNote()); ?></span>
                                        <?php endif; ?>
                                        <?php if ($line->isInquiry()) : ?>
                                            <span class="block text-sm text-ink-muted" data-cart-made-to-measure><?= esc(lang('Cart.madeToMeasure')); ?></span>
                                        <?php endif; ?>
                                        <?php if (! $line->isAvailable()) : ?>
                                            <span class="block text-sm text-amber-800"><?= esc((string) $line->issueMessage()); ?></span>
                                        <?php endif; ?>
                                        <?php if ($line->isAvailable() && $line->nextTier !== null) : ?>
                                            <?php // Quantity prices: what buying a little more would cost ?>
                                            <span class="mt-1 block text-sm text-accent-ink" data-cart-next-tier><?= esc(lang('Cart.nextTier', [$line->nextTier['min'], format_money($line->nextTier['price']), $line->nextTier['min'] - $line->quantity])); ?></span>
                                        <?php endif; ?>
                                        <span class="mt-1 block text-sm text-ink-muted tabular-nums">
                                            <?= esc(lang('Cart.perUnit', [format_money($line->unitPriceGross)])); ?>
                                            <?php if ($line->hasTierPrice()) : ?>
                                                <span class="text-xs" data-cart-tier-price>(<?= esc(lang('Cart.tierPrice', [format_money($line->basePriceGross)])); ?>)</span>
                                            <?php endif; ?>
                                        </span>
                                    </div>

                                    <div class="flex items-center justify-between gap-4 sm:flex-col sm:items-end">
                                        <?php if ($line->isInquiry()) : ?>
                                            <span class="tabular-nums" data-cart-fixed-quantity><?= esc((string) $line->quantity); ?> ×</span>
                                        <?php else : ?>
                                            <?php $qtyId = 'qty-' . $line->itemId; ?>
                                            <div class="flex items-stretch overflow-hidden rounded-control border-2 border-line bg-surface">
                                                <form action="<?= esc(url_to('cart-update', $line->itemId)); ?>" method="post" <?= $htmx(url_to('cart-update', $line->itemId)); ?>>
                                                    <?= csrf_field(); ?>
                                                    <input type="hidden" name="quantity" value="<?= esc((string) max(1, $line->quantity - 1), 'attr'); ?>">
                                                    <button type="submit" id="qty-dec-<?= esc((string) $line->itemId, 'attr'); ?>" class="<?= $step; ?>" aria-label="<?= esc(lang('Cart.decrease', [$line->name]), 'attr'); ?>" <?= $line->quantity <= 1 ? 'disabled' : ''; ?>>−</button>
                                                </form>
                                                <form action="<?= esc(url_to('cart-update', $line->itemId)); ?>" method="post" <?= $htmx(url_to('cart-update', $line->itemId)); ?> hx-trigger="change">
                                                    <?= csrf_field(); ?>
                                                    <label for="<?= esc($qtyId, 'attr'); ?>" class="sr-only"><?= esc(lang('Cart.quantityFor', [$line->name])); ?></label>
                                                    <input type="number" id="<?= esc($qtyId, 'attr'); ?>" name="quantity" min="1" max="<?= esc((string) $max, 'attr'); ?>"
                                                        value="<?= esc((string) $line->quantity, 'attr'); ?>" required inputmode="numeric"
                                                        class="h-9 w-12 border-x-2 border-line bg-transparent text-center font-bold tabular-nums [appearance:textfield] focus:outline-none [&::-webkit-inner-spin-button]:appearance-none">
                                                    <noscript><button type="submit" class="px-2 text-xs caps"><?= esc(lang('Cart.update')); ?></button></noscript>
                                                </form>
                                                <form action="<?= esc(url_to('cart-update', $line->itemId)); ?>" method="post" <?= $htmx(url_to('cart-update', $line->itemId)); ?>>
                                                    <?= csrf_field(); ?>
                                                    <input type="hidden" name="quantity" value="<?= esc((string) min($max, $line->quantity + 1), 'attr'); ?>">
                                                    <button type="submit" id="qty-inc-<?= esc((string) $line->itemId, 'attr'); ?>" class="<?= $step; ?>" aria-label="<?= esc(lang('Cart.increase', [$line->name]), 'attr'); ?>" <?= $line->quantity >= $max ? 'disabled' : ''; ?>>+</button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                        <div class="flex items-center gap-3">
                                            <span class="text-lg font-bold whitespace-nowrap tabular-nums"><?= esc(format_money($line->lineTotalGross)); ?></span>
                                            <form action="<?= esc(url_to('cart-remove', $line->itemId)); ?>" method="post" <?= $htmx(url_to('cart-remove', $line->itemId)); ?>>
                                                <?= csrf_field(); ?>
                                                <button type="submit" id="qty-remove-<?= esc((string) $line->itemId, 'attr'); ?>" class="inline-flex size-8 items-center justify-center rounded-full border-2 border-line text-ink-muted transition-colors hover:border-control hover:text-ink" aria-label="<?= esc(lang('Cart.removeItem', [$line->name]), 'attr'); ?>" title="<?= esc(lang('Cart.remove'), 'attr'); ?>">
                                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6l-12 12"/><path d="M6 6l12 12"/></svg>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if ($totals->lines !== [] && ($freeShipping ?? null) !== null) : ?>
                        <div class="mt-4 rounded-card border-2 border-dashed border-line px-4 py-3 text-sm" data-free-shipping>
                            <?php if ($freeShipping->isReached()) : ?>
                                <p class="font-bold text-accent-ink"><?= esc(lang('Cart.freeShippingReached')); ?></p>
                            <?php else : ?>
                                <p><?= esc(lang('Cart.freeShippingRemaining', [format_money($freeShipping->remainingGross())])); ?></p>
                            <?php endif; ?>
                            <progress class="progress-shop mt-2 h-2 w-full" max="100" value="<?= esc((string) $freeShipping->percent(), 'attr'); ?>"
                                aria-label="<?= esc(lang('Cart.freeShippingProgress'), 'attr'); ?>"><?= esc((string) $freeShipping->percent()); ?> %</progress>
                        </div>
                    <?php endif; ?>
                </section>

                <?php if ($totals->lines !== []) : ?>
                    <form action="<?= esc(url_to('cart-shipping')); ?>" method="post" <?= $htmx(url_to('cart-shipping')); ?> hx-trigger="change, submit">
                        <?= csrf_field(); ?>
                        <fieldset class="space-y-3">
                            <legend class="<?= $heading; ?> mb-4"><?= esc(lang('Cart.shippingMethods')); ?></legend>
                            <?php if ($shippingOptions === []) : ?>
                                <p class="text-sm text-ink-muted"><?= esc(lang('Cart.noShipping')); ?></p>
                            <?php endif; ?>
                            <?php foreach ($shippingOptions as $option) : ?>
                                <label class="<?= $choice; ?>">
                                    <input type="radio" id="cart-shipping-<?= esc($option->code, 'attr'); ?>" name="shipping_method_code" value="<?= esc($option->code, 'attr'); ?>"
                                        <?= $totals->shipping?->code === $option->code ? 'checked' : ''; ?>>
                                    <span>
                                        <span class="block font-bold"><?= esc($option->name); ?></span>
                                        <?php if ($option->description !== null) : ?>
                                            <span class="block text-sm text-ink-muted"><?= esc($option->description); ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="font-bold whitespace-nowrap"><?= esc($option->isFree() ? lang('Cart.free') : format_money($option->priceGross)); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                        <?php if ($shippingOptions !== []) : ?>
                            <noscript><button type="submit" class="btn btn-secondary btn-sm mt-3"><?= esc(lang('Cart.choose')); ?></button></noscript>
                        <?php endif; ?>
                    </form>

                    <form action="<?= esc(url_to('cart-payment')); ?>" method="post" <?= $htmx(url_to('cart-payment')); ?> hx-trigger="change, submit">
                        <?= csrf_field(); ?>
                        <fieldset class="space-y-3">
                            <legend class="<?= $heading; ?> mb-4"><?= esc(lang('Cart.paymentMethods')); ?></legend>
                            <?php if ($paymentOptions === []) : ?>
                                <p class="text-sm text-ink-muted"><?= esc(lang('Cart.noPayment')); ?></p>
                            <?php endif; ?>
                            <?php foreach ($paymentOptions as $option) : ?>
                                <label class="<?= $choice; ?>">
                                    <input type="radio" id="cart-payment-<?= esc($option->code, 'attr'); ?>" name="payment_method_code" value="<?= esc($option->code, 'attr'); ?>"
                                        <?= $totals->payment?->code === $option->code ? 'checked' : ''; ?>>
                                    <span>
                                        <span class="block font-bold"><?= esc($option->name); ?></span>
                                        <?php if ($option->description !== null) : ?>
                                            <span class="block text-sm text-ink-muted"><?= esc($option->description); ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($option->feeGross > 0) : ?>
                                        <span class="font-bold whitespace-nowrap"><?= esc(format_money($option->feeGross)); ?></span>
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                        <?php if ($paymentOptions !== []) : ?>
                            <noscript><button type="submit" class="btn btn-secondary btn-sm mt-3"><?= esc(lang('Cart.choose')); ?></button></noscript>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>

            <?php if ($totals->lines !== []) : ?>
                <aside aria-labelledby="cart-summary" class="space-y-5 lg:sticky lg:top-36 lg:border-l-2 lg:border-line lg:pl-8">
                    <h2 id="cart-summary" class="<?= $heading; ?>"><?= esc(lang('Cart.summary')); ?></h2>

                    <?= $this->include('IgniterShop\Cart\Views\Shop\_coupon'); ?>

                    <dl class="space-y-2 border-t-2 border-line pt-4 text-sm">
                        <div class="flex justify-between">
                            <dt><?= esc(lang('Cart.subtotal')); ?></dt>
                            <dd class="tabular-nums"><?= esc(format_money($totals->subtotalGross)); ?></dd>
                        </div>
                        <div class="flex justify-between">
                            <dt><?= esc(lang('Cart.shipping')); ?></dt>
                            <dd class="tabular-nums<?= $totals->shipping !== null && $totals->shippingGross === 0 ? ' font-bold text-accent-ink' : ''; ?>"><?= esc($totals->shipping === null ? lang('Cart.notChosen') : ($totals->shippingGross === 0 ? lang('Cart.free') : format_money($totals->shippingGross))); ?></dd>
                        </div>
                        <?php if ($totals->paymentFeeGross > 0) : ?>
                            <div class="flex justify-between">
                                <dt><?= esc(lang('Cart.paymentFee')); ?></dt>
                                <dd class="tabular-nums"><?= esc(format_money($totals->paymentFeeGross)); ?></dd>
                            </div>
                        <?php endif; ?>
                        <?php foreach ($totals->discounts as $discount) : ?>
                            <div class="flex justify-between font-bold text-accent-ink" data-discount>
                                <dt><?= esc($discount['name']); ?></dt>
                                <dd class="tabular-nums"><?= esc($discount['gross'] > 0 ? '−' . format_money($discount['gross']) : lang('Cart.coupon.freeShipping')); ?></dd>
                            </div>
                        <?php endforeach; ?>
                        <div class="flex flex-wrap items-baseline justify-between gap-x-4 pt-2">
                            <dt class="font-display text-2xl leading-tight"><?= esc(lang('Cart.total')); ?></dt>
                            <dd class="font-display text-4xl whitespace-nowrap tabular-nums" data-cart-total><?= esc(format_money($totals->totalGross)); ?></dd>
                        </div>
                        <?php if ($totals->vatPayer) : ?>
                            <div class="flex justify-between text-xs text-ink-muted" data-cart-vat>
                                <dt><?= esc(lang('Cart.vatIncluded')); ?></dt>
                                <dd class="tabular-nums"><?= esc(format_money($totals->totalVat)); ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>

                    <?php if ($totals->vatPayer) : ?>
                        <details class="text-xs text-ink-muted">
                            <summary class="cursor-pointer"><?= esc(lang('Cart.vatBreakdown')); ?></summary>
                            <table class="mt-2 w-full text-right" data-vat-breakdown>
                                <caption class="sr-only"><?= esc(lang('Cart.vatBreakdown')); ?></caption>
                                <thead>
                                    <tr>
                                        <th scope="col" class="text-left"><?= esc(lang('Cart.vatRate')); ?></th>
                                        <th scope="col"><?= esc(lang('Cart.net')); ?></th>
                                        <th scope="col"><?= esc(lang('Cart.vat')); ?></th>
                                        <th scope="col"><?= esc(lang('Cart.gross')); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($totals->vatBreakdown as $row) : ?>
                                        <tr>
                                            <th scope="row" class="text-left font-normal"><?= esc($row->rate); ?> %</th>
                                            <td><?= esc(format_money($row->netCents())); ?></td>
                                            <td><?= esc(format_money($row->vatCents)); ?></td>
                                            <td><?= esc(format_money($row->grossCents)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </details>
                    <?php endif; ?>

                    <?php $checkoutUrl = route_to('checkout'); ?>
                    <?php if (is_string($checkoutUrl) && ! $totals->hasUnavailableLines()) : ?>
                        <a href="<?= esc($checkoutUrl, 'attr'); ?>" class="btn btn-primary flex w-full py-4 text-lg"><?= esc(lang('Checkout.continue')); ?> →</a>
                    <?php endif; ?>
                    <p class="text-center text-xs caps text-ink-muted"><?= esc(lang('Cart.secure')); ?></p>
                </aside>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
