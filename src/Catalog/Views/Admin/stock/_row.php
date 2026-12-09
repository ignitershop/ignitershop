<?php

/**
 * One variant of the stock page, with its inline stock change. The form
 * swaps the row.
 *
 * @var array{id: int, productId: int, sku: string, product: string, label: string, stock: int, madeToOrder: bool, low: bool} $row
 */
$historyUrl = url_to('admin-catalog-variant-edit', $row['productId'], $row['id']) . '#stock-movements';
?>
<tr id="stock-row-<?= $row['id']; ?>">
    <td>
        <a href="<?= url_to('admin-catalog-product-edit', $row['productId']); ?>"><?= esc($row['product']); ?></a>
        <?php if ($row['label'] !== ''): ?>
            <div class="text-secondary small"><?= esc($row['label']); ?></div>
        <?php endif; ?>
    </td>
    <td class="text-secondary"><?= esc($row['sku']); ?></td>
    <td class="text-end">
        <span class="<?= $row['low'] ? 'text-danger fw-bold' : ''; ?>" data-stock="<?= $row['id']; ?>"><?= esc((string) $row['stock']); ?></span>
        <?php if ($row['madeToOrder']): ?>
            <span class="badge bg-azure-lt ms-1"><?= lang('Catalog.availability.badge'); ?></span>
        <?php endif; ?>
    </td>
    <td>
        <form method="post" action="<?= url_to('admin-catalog-stock-adjust', $row['id']); ?>" class="d-flex gap-1"
              hx-post="<?= url_to('admin-catalog-stock-adjust', $row['id']); ?>" hx-target="closest tr" hx-swap="outerHTML">
            <?= csrf_field(); ?>
            <input type="hidden" name="context" value="list">
            <select name="mode" class="form-select form-select-sm w-auto" aria-label="<?= esc(lang('Catalog.stock.mode'), 'attr'); ?>">
                <?php foreach (['add', 'remove', 'set'] as $mode): ?>
                    <option value="<?= $mode; ?>"><?= lang('Catalog.stock.modes.' . $mode); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" name="quantity" min="0" max="999999" step="1" required class="form-control form-control-sm stock-quantity" placeholder="<?= esc(lang('Catalog.placeholders.stockQuantity'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.stock.quantity'), 'attr'); ?>">
            <button type="submit" class="btn btn-sm"><?= lang('Catalog.admin.save'); ?></button>
        </form>
    </td>
    <td><a href="<?= esc($historyUrl, 'attr'); ?>" class="btn btn-sm btn-ghost-secondary"><?= icon('history'); ?><?= lang('Catalog.stock.history'); ?></a></td>
</tr>
