<?php
/**
 * A price, with the struck-through price and the Omnibus line when it is
 * a discount. Phrasing content only, so it can sit inside a <label>.
 *
 * @var IgniterShop\Shop\ViewModels\PriceTag $price
 * @var bool                             $priceFrom whether to prefix "from"
 */
// A section for businesses: the price without VAT first, with VAT below
$shown    = $price->showsNet() ? (int) $price->priceNet : $price->priceGross;
$compare  = $price->showsNet() ? $price->compareAtNet : $price->compareAtGross;
$lowest   = $price->showsNet() ? $price->lowestPriorNet : $price->lowestPriorGross;
$current  = format_money($shown);
$withNote = static fn (string $amount): string => $price->showsNet() ? lang('Shop.price.withoutVat', [$amount]) : $amount;
?>
<span class="block">
    <?php if ($price->isDiscounted()): ?>
        <span class="sr-only"><?= esc(lang('Shop.price.compareAt')); ?>:</span>
        <s class="text-stone-500"><?= esc(format_money((int) $compare)); ?></s>
        <span class="sr-only"><?= esc(lang('Shop.price.current')); ?>:</span>
    <?php endif; ?>
    <strong class="<?= $price->isDiscounted() ? 'text-red-700' : ''; ?>"><?= esc($withNote($priceFrom ? lang('Shop.price.from', [$current]) : $current)); ?></strong>
</span>
<?php if ($price->showsNet()): ?>
    <span class="block text-sm text-ink-muted"><?= esc(lang('Shop.price.withVat', [format_money($price->priceGross)])); ?></span>
<?php endif; ?>
<?php if ($price->isDiscounted()): ?>
    <span class="block text-sm text-stone-600" data-omnibus><?= esc(lang('Shop.price.lowestPrior', [$withNote(format_money((int) $lowest))])); ?></span>
<?php endif; ?>
