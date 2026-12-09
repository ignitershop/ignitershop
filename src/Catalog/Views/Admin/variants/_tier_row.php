<?php

/**
 * One quantity price of a variant: from how many pieces, at what price
 * (euros with VAT, like the variant's price).
 *
 * @var int|string                           $index
 * @var array{min: string, price: string}    $row
 * @var array<string, string>                $errors
 */
$min   = $errors['tiers.' . $index . '.min'] ?? null;
$price = $errors['tiers.' . $index . '.price'] ?? null;
?>
<div class="row g-2 align-items-start mb-2 tier-row">
    <div class="col-5">
        <label class="visually-hidden" for="tier-<?= esc((string) $index, 'attr'); ?>-min"><?= lang('Catalog.tiers.min'); ?></label>
        <div class="input-group">
            <span class="input-group-text"><?= lang('Catalog.tiers.fromLabel'); ?></span>
            <input type="number" min="2" step="1" class="form-control<?= $min === null ? '' : ' is-invalid'; ?>" id="tier-<?= esc((string) $index, 'attr'); ?>-min"
                   name="tiers[<?= esc((string) $index, 'attr'); ?>][min]"<?= field_aria('tier-' . $index . '-min', false, $min !== null); ?> value="<?= esc($row['min'], 'attr'); ?>" placeholder="50">
            <span class="input-group-text"><?= lang('Catalog.tiers.pieces'); ?></span>
        </div>
        <?php if ($min !== null): ?><div class="invalid-feedback d-block" id="tier-<?= esc((string) $index, 'attr'); ?>-min-error"><?= esc($min); ?></div><?php endif; ?>
    </div>
    <div class="col-5">
        <label class="visually-hidden" for="tier-<?= esc((string) $index, 'attr'); ?>-price"><?= lang('Catalog.tiers.price'); ?></label>
        <div class="input-group">
            <input type="text" inputmode="decimal" class="form-control<?= $price === null ? '' : ' is-invalid'; ?>" id="tier-<?= esc((string) $index, 'attr'); ?>-price"
                   name="tiers[<?= esc((string) $index, 'attr'); ?>][price]"<?= field_aria('tier-' . $index . '-price', false, $price !== null); ?> value="<?= esc($row['price'], 'attr'); ?>" placeholder="0,90">
            <span class="input-group-text"><?= esc(lang('Catalog.tiers.perPiece', ['currency' => currency_symbol()])); ?></span>
        </div>
        <?php if ($price !== null): ?><div class="invalid-feedback d-block" id="tier-<?= esc((string) $index, 'attr'); ?>-price-error"><?= esc($price); ?></div><?php endif; ?>
    </div>
    <div class="col-2">
        <button type="button" class="btn btn-ghost-danger btn-icon" x-on:click="remove($event)" title="<?= esc(lang('Catalog.tiers.remove'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.tiers.remove'), 'attr'); ?>"><?= icon('trash'); ?></button>
    </div>
</div>
