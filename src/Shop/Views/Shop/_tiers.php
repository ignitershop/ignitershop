<?php
/**
 * Quantity prices of a product: a table per variant (only the chosen
 * one shows) and a live line with the price at the chosen quantity
 * (productTiers in public/assets/js/product-tiers.js).
 *
 * @var IgniterShop\Shop\ViewModels\ProductView $product
 * @var bool                                $chooses whether the variants have their own quantity prices (one table each); otherwise one table
 */
$net = $product->variants[0]->price->showsNet();
?>
<div class="rounded-card border border-line bg-surface px-4 py-3" data-tier-table x-show="hasTiers()">
    <p class="font-medium"><?= esc(lang('Shop.tiers.title')); ?></p>
    <?php foreach ($chooses ? $product->variants : array_slice($product->variants, 0, 1) as $variant): ?>
        <?php if ($variant->tiers === []) {
            continue;
        } ?>
        <table class="mt-2 w-full max-w-sm text-sm"<?= $chooses ? ' x-show="isVariant(' . $variant->id . ')"' : ''; ?>>
            <tbody>
                <?php foreach ($variant->tierRows() as $row): ?>
                    <tr class="border-b border-line last:border-0">
                        <td class="py-1 pr-4 text-ink-muted"><?= esc($row['to'] === null ? lang('Shop.tiers.from', [$row['from']]) : lang('Shop.tiers.range', [$row['from'], $row['to']])); ?></td>
                        <td class="py-1 text-right font-medium tabular-nums"><?= esc(format_money($row['amount'])); ?><?= $net ? ' ' . esc(lang('Shop.tiers.withoutVat')) : ''; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>
    <p class="mt-2 text-sm" aria-live="polite" hidden x-bind:hidden="false" x-text="summary"></p>
</div>
