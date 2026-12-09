<?php

/**
 * The small form of a quick edit in a product list cell
 * (public/assets/js/product-list.js, quickEdit): Enter saves, Esc or the
 * cross loads the row again. A status is saved as soon as it is chosen.
 *
 * @var array<string, mixed>  $row
 * @var string                $field    price, stock or status
 * @var string                $value    the value shown in the field
 * @var string                $error    why the last save was refused, or empty
 * @var array<string, string> $statuses
 */
$id      = (int) $row['id'];
$invalid = $error !== '' ? ' is-invalid' : '';
$aria    = field_aria('quick-edit-' . $id, false, $error !== '');
$label   = lang(match ($field) {
    'price' => 'Catalog.fields.price_gross',
    'stock' => 'Catalog.fields.stock_on_hand',
    default => 'Catalog.fields.status',
});
?>
<form method="post" action="<?= url_to('admin-catalog-product-quick', $id); ?>" class="quick-edit"
      hx-post="<?= url_to('admin-catalog-product-quick', $id); ?>" hx-target="closest tr" hx-swap="outerHTML"
      x-data="quickEdit" data-cancel-url="<?= esc(url_to('admin-catalog-product-row', $id), 'attr'); ?>" x-on:keydown.escape.prevent="cancel()">
    <?= csrf_field(); ?>
    <input type="hidden" name="field" value="<?= esc($field, 'attr'); ?>">
    <div class="input-group input-group-sm flex-nowrap">
        <?php if ($field === 'status'): ?>
            <select name="value" class="form-select<?= $invalid; ?>" autofocus x-on:change="save()" aria-label="<?= esc($label, 'attr'); ?>"<?= $aria; ?>>
                <?php foreach ($statuses as $code => $statusLabel): ?>
                    <option value="<?= esc($code, 'attr'); ?>"<?= $code === $value ? ' selected' : ''; ?>><?= esc($statusLabel); ?></option>
                <?php endforeach; ?>
            </select>
        <?php elseif ($field === 'price'): ?>
            <input type="text" name="value" value="<?= esc($value, 'attr'); ?>" class="form-control text-end quick-edit-input<?= $invalid; ?>"
                   inputmode="decimal" autocomplete="off" autofocus aria-label="<?= esc($label, 'attr'); ?>"<?= $aria; ?>>
            <span class="input-group-text"><?= esc(currency_symbol()); ?></span>
        <?php else: ?>
            <input type="number" name="value" value="<?= esc($value, 'attr'); ?>" class="form-control text-end quick-edit-input<?= $invalid; ?>"
                   step="1" autocomplete="off" autofocus aria-label="<?= esc($label, 'attr'); ?>"<?= $aria; ?>>
        <?php endif; ?>
        <button type="submit" class="btn btn-icon btn-primary" aria-label="<?= esc(lang('Catalog.admin.save'), 'attr'); ?>"><?= icon('check'); ?></button>
        <button type="button" class="btn btn-icon" x-on:click="cancel()" aria-label="<?= esc(lang('Catalog.admin.cancel'), 'attr'); ?>"><?= icon('x'); ?></button>
    </div>
    <?php if ($error !== ''): ?>
        <div class="invalid-feedback d-block text-start" id="quick-edit-<?= $id; ?>-error"><?= esc($error); ?></div>
    <?php endif; ?>
</form>
