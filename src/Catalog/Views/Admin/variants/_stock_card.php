<?php

use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Enums\StockReason;

/**
 * The stock movements of a variant with the form that changes its stock.
 * The form swaps the whole card; the current stock in the variant form is
 * refreshed out of band.
 *
 * @var ProductVariant                                                                                                                                                       $variant
 * @var list<array{date: string, change: string, increase: bool, after: int, reason: string, reference: string, referenceUrl: string|null, user: string, note: string, sku: string}> $movements
 * @var list<StockReason>                                                                                                                                                    $reasons
 * @var bool                                                                                                                                                                 $oob     whether to refresh the current stock out of band
 */
?>
<div class="card mb-3" id="stock-movements">
    <div class="card-header">
        <h3 class="card-title"><?= lang('Catalog.stock.movements'); ?></h3>
        <div class="card-actions">
            <span class="badge bg-secondary-lt"><?= lang('Catalog.stock.current'); ?>: <?= esc((string) $variant->stock_on_hand); ?></span>
        </div>
    </div>
    <?php if ($variant->track_stock): ?>
        <div class="card-body border-bottom">
            <form method="post" action="<?= url_to('admin-catalog-stock-adjust', $variant->id); ?>"
                  hx-post="<?= url_to('admin-catalog-stock-adjust', $variant->id); ?>" hx-target="#stock-movements" hx-swap="outerHTML">
                <?= csrf_field(); ?>
                <input type="hidden" name="context" value="variant">
                <h4 class="subheader"><?= lang('Catalog.stock.adjust'); ?></h4>
                <div class="row g-2">
                    <div class="col-7">
                        <label class="form-label" for="stock-mode"><?= lang('Catalog.stock.mode'); ?></label>
                        <select class="form-select" id="stock-mode" name="mode">
                            <?php foreach (['add', 'remove', 'set'] as $mode): ?>
                                <option value="<?= $mode; ?>"><?= lang('Catalog.stock.modes.' . $mode); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-5">
                        <label class="form-label" for="stock-quantity"><?= lang('Catalog.stock.quantity'); ?></label>
                        <input type="number" class="form-control" id="stock-quantity" name="quantity" min="0" max="999999" step="1" placeholder="<?= esc(lang('Catalog.placeholders.stockQuantity'), 'attr'); ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="stock-reason"><?= lang('Catalog.stock.reason'); ?></label>
                        <select class="form-select" id="stock-reason" name="reason">
                            <?php foreach ($reasons as $reason): ?>
                                <option value="<?= esc($reason->value, 'attr'); ?>"><?= esc($reason->label()); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="stock-note"><?= lang('Catalog.stock.note'); ?></label>
                        <input type="text" class="form-control" id="stock-note" name="note" maxlength="255" placeholder="<?= esc(lang('Catalog.placeholders.stockNote'), 'attr'); ?>">
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary w-100"><?= lang('Catalog.stock.apply'); ?></button>
                    </div>
                </div>
            </form>
        </div>
    <?php else: ?>
        <div class="card-body border-bottom text-secondary small"><?= lang('Catalog.stock.notTracked'); ?></div>
    <?php endif; ?>
    <?php if ($movements === []): ?>
        <div class="card-body text-secondary"><?= lang('Catalog.stock.noMovements'); ?></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table card-table table-sm" data-stock-movements>
                <thead>
                <tr>
                    <th><?= lang('Catalog.stock.date'); ?></th>
                    <th class="text-end"><?= lang('Catalog.stock.change'); ?></th>
                    <th class="text-end"><?= lang('Catalog.stock.after'); ?></th>
                    <th><?= lang('Catalog.stock.reason'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($movements as $movement): ?>
                    <tr>
                        <td class="text-nowrap small"><?= esc($movement['date']); ?><div class="text-secondary"><?= esc($movement['user']); ?></div></td>
                        <td class="text-end text-nowrap <?= $movement['increase'] ? 'text-success' : 'text-danger'; ?>"><?= esc($movement['change']); ?></td>
                        <td class="text-end"><?= esc((string) $movement['after']); ?></td>
                        <td class="small">
                            <?= esc($movement['reason']); ?>
                            <?php if ($movement['reference'] !== ''): ?>
                                <div>
                                    <?php if ($movement['referenceUrl'] !== null): ?>
                                        <a href="<?= esc($movement['referenceUrl'], 'attr'); ?>"><?= esc($movement['reference']); ?></a>
                                    <?php else: ?>
                                        <?= esc($movement['reference']); ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($movement['note'] !== ''): ?>
                                <div class="text-secondary"><?= esc($movement['note']); ?></div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php if ($oob): ?>
    <span id="variant-stock-current" hx-swap-oob="true"><?= esc((string) $variant->stock_on_hand); ?></span>
<?php endif; ?>
