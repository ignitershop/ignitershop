<?php

use IgniterShop\Catalog\ViewModels\ProductPriceCard;

/**
 * The "Price and stock" card of the Details tab. It sits inside the
 * product form, so its fields belong to the forms of _price_card_forms
 * (form attribute), which swap this card. More than one variant: a
 * summary with a link to the Variants tab.
 *
 * @var ProductPriceCard                                $card
 * @var array{price: string, compare_at_price: string} $form   the price fields as shown
 * @var array<string, string>                           $errors
 */
$variant      = $card->single();
$priceError   = $errors['price'] ?? null;
$compareError = $errors['compare_at_price'] ?? null;
?>
<div class="card mb-3" id="product-price-card">
    <div class="card-header"><h3 class="card-title"><?= lang('Catalog.admin.products.priceAndStock'); ?></h3></div>
    <?php if ($variant !== null): ?>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label required" for="quick-price"><?= lang('Catalog.fields.price_gross'); ?></label>
                <div class="input-group">
                    <input type="text" inputmode="decimal" class="form-control<?= $priceError === null ? '' : ' is-invalid'; ?>" id="quick-price" name="price"<?= field_aria('quick-price', false, $priceError !== null); ?>
                           value="<?= esc($form['price'], 'attr'); ?>" form="product-price-form" autocomplete="off" placeholder="<?= esc(lang('Catalog.placeholders.price'), 'attr'); ?>">
                    <span class="input-group-text"><?= esc(currency_symbol()); ?></span>
                </div>
                <?php if ($priceError !== null): ?>
                    <div class="invalid-feedback d-block" id="quick-price-error"><?= esc($priceError); ?></div>
                <?php endif; ?>
            </div>
            <details class="form-advanced mb-3"<?= $compareError !== null || $form['compare_at_price'] !== '' ? ' open' : ''; ?>>
                <summary><?= lang('Catalog.admin.advanced.title'); ?></summary>
                <div class="form-advanced-body">
                    <label class="form-label" for="quick-compare-at-price"><?= lang('Catalog.fields.compare_at_price_gross'); ?></label>
                    <div class="input-group">
                        <input type="text" inputmode="decimal" class="form-control<?= $compareError === null ? '' : ' is-invalid'; ?>" id="quick-compare-at-price" name="compare_at_price"<?= field_aria('quick-compare-at-price', false, $compareError !== null); ?>
                               value="<?= esc($form['compare_at_price'], 'attr'); ?>" form="product-price-form" autocomplete="off">
                        <span class="input-group-text"><?= esc(currency_symbol()); ?></span>
                    </div>
                    <?php if ($compareError !== null): ?>
                        <div class="invalid-feedback d-block" id="quick-compare-at-price-error"><?= esc($compareError); ?></div>
                    <?php endif; ?>
                </div>
            </details>
            <button type="submit" class="btn w-100" form="product-price-form"><?= lang('Catalog.admin.products.savePrice'); ?></button>
        </div>
        <div class="card-body border-top">
            <div class="d-flex align-items-center mb-2">
                <h4 class="subheader mb-0"><?= lang('Catalog.stock.title'); ?></h4>
                <span class="badge bg-secondary-lt ms-auto" data-quick-stock><?= lang('Catalog.stock.current'); ?>: <?= esc((string) $variant->stock_on_hand); ?></span>
            </div>
            <?php if ($variant->track_stock): ?>
                <div class="d-flex gap-1">
                    <select name="mode" class="form-select form-select-sm w-auto" form="product-stock-form" aria-label="<?= esc(lang('Catalog.stock.mode'), 'attr'); ?>">
                        <?php foreach (['add', 'remove', 'set'] as $mode): ?>
                            <option value="<?= $mode; ?>"><?= lang('Catalog.stock.modes.' . $mode); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="quantity" min="0" max="999999" step="1" required class="form-control form-control-sm stock-quantity" form="product-stock-form"
                           placeholder="<?= esc(lang('Catalog.placeholders.stockQuantity'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.stock.quantity'), 'attr'); ?>">
                    <button type="submit" class="btn btn-sm" form="product-stock-form"><?= lang('Catalog.admin.save'); ?></button>
                </div>
            <?php else: ?>
                <p class="text-secondary small mb-0"><?= lang('Catalog.stock.notTracked'); ?></p>
            <?php endif; ?>
        </div>
        <div class="card-footer">
            <a href="#variants" x-on:click.prevent="show('variants')"><?= lang('Catalog.admin.products.editVariant'); ?></a>
        </div>
    <?php else: ?>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-6"><?= lang('Catalog.fields.price_gross'); ?></dt>
                <dd class="col-6 text-end" data-price-range><?= esc($card->priceRange()); ?></dd>
                <dt class="col-6"><?= lang('Catalog.admin.products.totalStock'); ?></dt>
                <dd class="col-6 text-end mb-0" data-total-stock><?= $card->tracksStock() ? esc((string) $card->totalStock()) : lang('Catalog.admin.variants.notTracked'); ?></dd>
            </dl>
        </div>
        <div class="card-footer">
            <a href="#variants" x-on:click.prevent="show('variants')"><?= lang('Catalog.admin.products.manageVariants', [$card->count()]); ?></a>
        </div>
    <?php endif; ?>
</div>
