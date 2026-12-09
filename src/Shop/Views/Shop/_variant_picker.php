<?php
/**
 * A compact picker for variants that differ in one option (e.g. colour):
 * the values as buttons, the chosen one named in the legend, its stock
 * (and price, when the variants cost differently) below. Sold-out values
 * are struck through and cannot be chosen. Plain radio inputs, so it
 * works without JavaScript; variantPicker (public/assets/js/
 * variant-picker.js) only keeps the legend and the details in step.
 *
 * When every value has a colour swatch (Catalog › Options), the values
 * are colour squares with the name for screen readers and as a tooltip.
 * The colour is an SVG fill: the CSP forbids style attributes.
 *
 * @var IgniterShop\Shop\ViewModels\ProductView $product
 * @var string                              $option      the option's name
 * @var int|null                            $preselected
 */
$onePrice = $product->hasOnePrice();
$chosen   = '';
$swatches = true;

foreach ($product->variants as $variant) {
    if ($variant->id === $preselected) {
        $chosen = $variant->options[0]['value'];
    }

    $swatches = $swatches && ($variant->options[0]['swatch'] ?? null) !== null;
}

$chip = 'cursor-pointer rounded-control border-2 border-line bg-surface px-4 py-2 font-bold transition hover:border-control has-checked:border-accent has-checked:bg-accent has-checked:text-on-accent';
$tile = 'relative block size-12 cursor-pointer overflow-hidden rounded-control border-2 border-line transition hover:border-control has-checked:border-ink has-checked:shadow-[3px_3px_0_var(--color-offset)]';
$both = ' has-disabled:cursor-not-allowed has-disabled:text-ink-muted has-disabled:line-through has-disabled:opacity-60 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink';
?>
<fieldset class="space-y-3" x-data="variantPicker" data-variant-picker>
    <legend class="text-xs caps">
        <?= esc($option); ?>: <span class="font-normal text-ink-muted" data-picker-chosen><?= esc($chosen); ?></span>
    </legend>
    <div class="flex flex-wrap gap-2">
        <?php foreach ($product->variants as $variant): ?>
            <?php $available = $variant->stock->isPurchasable(); ?>
            <?php $title = $variant->options[0]['value'] . ($available ? '' : ' – ' . $variant->stock->label()); ?>
            <label class="<?= ($swatches ? $tile : $chip) . $both; ?>"
                   <?= $swatches || ! $available ? 'title="' . esc($swatches ? $title : $variant->stock->label(), 'attr') . '"' : ''; ?><?= $swatches ? ' data-swatch' : ''; ?>>
                <input type="radio" class="sr-only" name="variant_id" value="<?= esc((string) $variant->id); ?>" data-value="<?= esc($variant->options[0]['value'], 'attr'); ?>"
                    <?= $variant->id === $preselected ? 'checked' : ''; ?> <?= $available ? '' : 'disabled'; ?><?= $variant->personalized ? ' data-personalized' : ''; ?>>
                <?php if ($swatches): ?>
                    <svg class="size-full" viewBox="0 0 10 10" preserveAspectRatio="none" aria-hidden="true">
                        <rect width="10" height="10" fill="<?= esc((string) $variant->options[0]['swatch'], 'attr'); ?>"/>
                        <?php if (! $available): ?><path d="M0 10L10 0" stroke="currentColor" stroke-width="0.6"/><?php endif; ?>
                    </svg>
                    <span class="sr-only"><?= esc($variant->options[0]['value']); ?></span>
                <?php else: ?>
                    <?= esc($variant->options[0]['value']); ?>
                <?php endif; ?>
            </label>
        <?php endforeach; ?>
    </div>
    <?php if ($onePrice): ?>
        <?= $this->setVar('price', $product->variants[0]->price)->setVar('priceFrom', false)->include('IgniterShop\Shop\Views\Shop\_price'); ?>
    <?php endif; ?>
    <?php foreach ($product->variants as $variant): ?>
        <div data-variant-detail data-variant-id="<?= esc((string) $variant->id); ?>" x-bind:hidden="!isChosen(<?= $variant->id; ?>)"<?= $variant->id === $preselected ? '' : ' hidden'; ?>>
            <?php if (! $onePrice): ?>
                <?= $this->setVar('price', $variant->price)->setVar('priceFrom', false)->include('IgniterShop\Shop\Views\Shop\_price'); ?>
            <?php endif; ?>
            <p class="text-sm text-ink-muted"><?= esc($variant->stock->label()); ?></p>
        </div>
    <?php endforeach; ?>
</fieldset>
