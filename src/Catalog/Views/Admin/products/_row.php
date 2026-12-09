<?php

/**
 * One row of the product list. Price, stock and status open a small form
 * in place when clicked (quick edit, _quick_edit). The price and stock of
 * a product with several variants link to its variants instead.
 *
 * @var array<string, mixed>  $row
 * @var array<string, string> $statuses
 * @var string                $editing the cell open for a quick edit: price, stock, status or empty
 * @var string|null           $value   the submitted value, after a refused save
 * @var string                $error   why the save was refused
 */
$id       = (int) $row['id'];
$rowUrl   = url_to('admin-catalog-product-row', $id);
$variants = url_to('admin-catalog-product-edit', $id) . '#variants';
$quick    = static fn (string $field, string $shown): string => view('IgniterShop\Catalog\Views\Admin\products\_quick_edit', [
    'row'      => $row,
    'field'    => $field,
    'value'    => $value ?? $shown,
    'error'    => $error,
    'statuses' => $statuses,
], ['saveData' => false]);
$cellLabel = static fn (string $key): string => esc(lang('Catalog.admin.productTools.quickEdit', [lang($key), $row['name']]), 'attr');
$toVariants = esc(lang('Catalog.admin.productTools.editVariants'), 'attr');
?>
<tr id="product-row-<?= $id; ?>">
    <td>
        <input class="form-check-input m-0" type="checkbox" name="product_ids[]" value="<?= $id; ?>" form="product-bulk"
               x-on:change="count()" aria-label="<?= esc(lang('Catalog.admin.products.select', [$row['name']]), 'attr'); ?>">
    </td>
    <td>
        <?php if ($row['thumbnail'] !== null): ?>
            <img src="<?= esc($row['thumbnail']['url'], 'attr'); ?>" width="<?= esc((string) $row['thumbnail']['width'], 'attr'); ?>" height="<?= esc((string) $row['thumbnail']['height'], 'attr'); ?>" class="avatar avatar-md" alt="" loading="lazy" decoding="async">
        <?php else: ?>
            <span class="avatar avatar-md" aria-hidden="true"></span>
        <?php endif; ?>
    </td>
    <td><a href="<?= url_to('admin-catalog-product-edit', $id); ?>"><?= esc($row['name']); ?></a></td>
    <td><code><?= esc($row['sku']); ?></code></td>
    <td>
        <?php if ($editing === 'status'): ?>
            <?= $quick('status', (string) $row['statusValue']); ?>
        <?php else: ?>
            <button type="button" class="btn btn-link p-0 quick-edit-cell" hx-get="<?= esc($rowUrl . '?edit=status', 'attr'); ?>" hx-target="closest tr" hx-swap="outerHTML"
                    title="<?= $cellLabel('Catalog.fields.status'); ?>" aria-label="<?= $cellLabel('Catalog.fields.status'); ?>">
                <span class="badge <?= esc($row['statusBadge'], 'attr'); ?>"><?= esc($row['status']); ?></span>
            </button>
        <?php endif; ?>
    </td>
    <td class="text-end">
        <?php if ($editing === 'price'): ?>
            <?= $quick('price', (string) $row['priceEuros']); ?>
        <?php elseif (in_array('price', $row['editable'], true)): ?>
            <button type="button" class="btn btn-link p-0 quick-edit-cell" hx-get="<?= esc($rowUrl . '?edit=price', 'attr'); ?>" hx-target="closest tr" hx-swap="outerHTML"
                    title="<?= $cellLabel('Catalog.fields.price_gross'); ?>" aria-label="<?= $cellLabel('Catalog.fields.price_gross'); ?>"><?= esc($row['price']); ?></button>
        <?php else: ?>
            <a href="<?= esc($variants, 'attr'); ?>" title="<?= $toVariants; ?>"><?= esc($row['price']); ?></a>
        <?php endif; ?>
    </td>
    <td class="text-end">
        <?php if ($row['variantCount'] > 1): ?>
            <a href="<?= esc($variants, 'attr'); ?>" title="<?= $toVariants; ?>"><?= esc((string) $row['variantCount']); ?></a>
        <?php else: ?>
            <?= esc((string) $row['variantCount']); ?>
        <?php endif; ?>
    </td>
    <td class="text-end">
        <?php if ($editing === 'stock'): ?>
            <?= $quick('stock', (string) $row['stock']); ?>
        <?php elseif (in_array('stock', $row['editable'], true)): ?>
            <button type="button" class="btn btn-link p-0 quick-edit-cell" hx-get="<?= esc($rowUrl . '?edit=stock', 'attr'); ?>" hx-target="closest tr" hx-swap="outerHTML"
                    title="<?= $cellLabel('Catalog.fields.stock_on_hand'); ?>" aria-label="<?= $cellLabel('Catalog.fields.stock_on_hand'); ?>"><?= esc((string) $row['stock']); ?></button>
        <?php elseif ($row['variantCount'] > 1): ?>
            <a href="<?= esc($variants, 'attr'); ?>" title="<?= $toVariants; ?>"><?= esc((string) $row['stock']); ?></a>
        <?php else: ?>
            <span class="text-secondary"><?= lang('Catalog.admin.variants.notTracked'); ?></span>
        <?php endif; ?>
    </td>
    <td class="text-end text-nowrap">
        <a href="<?= url_to('admin-catalog-product-edit', $id); ?>" class="btn btn-icon btn-ghost-secondary btn-sm"
           title="<?= esc(lang('Catalog.admin.productTools.edit'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.productTools.edit'), 'attr'); ?>"><?= icon('pencil'); ?></a>
        <form method="post" action="<?= url_to('admin-catalog-product-duplicate', $id); ?>" class="d-inline">
            <?= csrf_field(); ?>
            <button type="submit" class="btn btn-icon btn-ghost-secondary btn-sm"
                    title="<?= esc(lang('Catalog.admin.productTools.duplicate'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.productTools.duplicate'), 'attr'); ?>"><?= icon('copy'); ?></button>
        </form>
    </td>
</tr>
