<?php

use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Libraries\Money;

/**
 * Step 2 of the CSV import: what the file would change, rows with errors
 * first. Applying saves the rows without errors.
 *
 * @var string                     $token
 * @var list<array<string, mixed>> $rows  rows with errors, then rows with changes
 * @var int                        $total
 * @var int                        $errorCount
 * @var int                        $changed
 */
$price  = static fn (int $cents): string => format_money($cents);
$status = static fn (string $code): string => ProductStatus::tryFrom($code)?->label() ?? $code;
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Catalog.admin.csv.previewTitle'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-catalog-products'); ?>"><?= lang('Catalog.admin.products.title'); ?></a></div>
        <h2 class="page-title"><?= lang('Catalog.admin.csv.previewTitle'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <p class="m-0"><?= lang('Catalog.admin.csv.summary', [$total, $changed, $errorCount]); ?></p>
            </div>
            <?php if ($rows === []): ?>
                <div class="empty">
                    <div class="empty-icon"><?= icon('circle-check'); ?></div>
                    <p class="empty-title"><?= lang('Catalog.admin.csv.nothing'); ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th class="w-1"><?= lang('Catalog.admin.csv.line'); ?></th>
                            <th><?= lang('Catalog.fields.skuColumn'); ?></th>
                            <th class="text-end"><?= lang('Catalog.fields.price_gross'); ?></th>
                            <th class="text-end"><?= lang('Catalog.fields.stock_on_hand'); ?></th>
                            <th><?= lang('Catalog.fields.status'); ?></th>
                            <th><?= lang('Catalog.admin.csv.errorsColumn'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr<?= $row['errors'] !== [] ? ' class="table-danger"' : ''; ?>>
                                <td class="text-secondary"><?= (int) $row['line']; ?></td>
                                <td><code><?= esc($row['sku']); ?></code></td>
                                <td class="text-end text-nowrap"><?= $row['price'] === null ? '' : esc($price($row['price'][0])) . ' → <strong>' . esc($price($row['price'][1])) . '</strong>'; ?></td>
                                <td class="text-end text-nowrap"><?= $row['stock'] === null ? '' : esc((string) $row['stock'][0]) . ' → <strong>' . esc((string) $row['stock'][1]) . '</strong>'; ?></td>
                                <td class="text-nowrap"><?= $row['status'] === null ? '' : esc($status($row['status'][0])) . ' → <strong>' . esc($status($row['status'][1])) . '</strong>'; ?></td>
                                <td class="text-danger"><?= esc(implode(' ', $row['errors'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="card-footer d-flex gap-2 align-items-center">
                <?php if ($changed > 0): ?>
                    <form method="post" action="<?= url_to('admin-catalog-products-import-apply'); ?>"
                          hx-confirm="<?= esc(lang('Catalog.admin.csv.applyConfirm', [$changed]), 'attr'); ?>"
                          data-confirm-tone="primary" data-confirm-label="<?= esc(lang('Catalog.admin.csv.apply', [$changed]), 'attr'); ?>">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="token" value="<?= esc($token, 'attr'); ?>">
                        <button type="submit" class="btn btn-primary"><?= icon('check'); ?><?= lang('Catalog.admin.csv.apply', [$changed]); ?></button>
                    </form>
                <?php endif; ?>
                <a href="<?= url_to('admin-catalog-products-import'); ?>" class="btn"><?= lang('Catalog.admin.csv.another'); ?></a>
                <?php if ($errorCount > 0 && $changed > 0): ?>
                    <span class="text-secondary ms-2"><?= lang('Catalog.admin.csv.errorsSkipped'); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
