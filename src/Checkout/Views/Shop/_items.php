<?php

/**
 * The items of the order summary.
 *
 * @var \IgniterShop\Cart\Data\CartTotals $totals
 */
?>
<ul class="mt-4 space-y-2 text-sm">
    <?php foreach ($totals->lines as $line) : ?>
        <li class="panel flex justify-between gap-4 px-4 py-3">
            <span><?= esc($line->name); ?><?php if ($line->variantLabel !== null) : ?> <span class="text-ink-muted">(<?= esc($line->variantLabel); ?>)</span><?php endif; ?> × <?= esc((string) $line->quantity); ?><?php if ($line->availabilityNote() !== null) : ?><span class="block text-xs text-ink-muted" data-checkout-made-to-order><?= esc((string) $line->availabilityNote()); ?></span><?php endif; ?></span>
            <span class="font-bold whitespace-nowrap"><?= esc(format_money($line->lineTotalGross)); ?></span>
        </li>
    <?php endforeach; ?>
</ul>
