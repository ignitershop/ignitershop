<?php

use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Enums\Availability;

/**
 * @var Product                                                       $product
 * @var string                                                        $productName
 * @var ProductVariant|null                                           $variant
 * @var array<string, mixed>                                          $form
 * @var array<string, string>                                         $errors
 * @var list<array{id: int, name: string, values: array<int, string>}> $options
 * @var string                                                        $action
 * @var list<array{price: string, validFrom: string}>                 $priceHistory
 * @var string                                                        $lowestPrice
 * @var array<string, mixed>|null                                     $stockCard    data of the stock movements card; null for a new variant
 * @var array<string, string>                                         $availability value => label
 */
$input = 'IgniterShop\Catalog\Views\Admin\partials\input';
$plain = ['saveData' => false];
$title = $variant === null ? lang('Catalog.admin.variants.new') : lang('Catalog.admin.variants.edit', [$variant->sku]);
// The advanced part opens for a made-to-order variant and when one of its fields has an error
$madeToOrder    = Availability::fromValue($form['availability'] ?? null)->isMadeToOrder();
$advancedFields = ['sku', 'gtin', 'weight_g', 'position', 'availability', 'lead_time_days', 'tiers'];
$advancedErrors = array_filter(array_keys($errors), static fn (string $key): bool => in_array($key, $advancedFields, true) || str_starts_with($key, 'tiers.'));
$tierRows       = array_values((array) ($form['tiers'] ?? []));
// Without JavaScript a few empty rows to fill in; with it one, and "add" for more
$spare = max(1, 3 - count($tierRows));
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $title; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle">
            <a href="<?= url_to('admin-catalog-product-edit', $product->id); ?>"><?= esc($productName); ?></a>
        </div>
        <div class="row align-items-center">
            <div class="col">
                <h2 class="page-title"><?= esc($title); ?></h2>
            </div>
            <?php if ($variant !== null && (int) $variant->is_default !== 1): ?>
                <div class="col-auto">
                    <form method="post" action="<?= url_to('admin-catalog-variant-delete', $product->id, $variant->id); ?>"
                          hx-boost="true" hx-confirm="<?= esc(lang('Catalog.admin.variants.deleteConfirm'), 'attr'); ?>">
                        <?= csrf_field(); ?>
                        <button type="submit" class="btn btn-outline-danger"><?= lang('Catalog.admin.variants.delete'); ?></button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?= view('IgniterShop\Catalog\Views\Admin\partials\errors', ['errors' => $errors], $plain); ?>
        <div class="row">
            <div class="col-lg-8">
                <form method="post" action="<?= esc($action, 'attr'); ?>" novalidate>
                    <?= csrf_field(); ?>
                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <?= view($input, ['name' => 'price', 'label' => lang('Catalog.fields.price_gross'), 'value' => (string) ($form['price'] ?? ''), 'errors' => $errors, 'required' => true, 'suffix' => currency_symbol(), 'hint' => lang('Catalog.admin.priceHint')], $plain); ?>
                                </div>
                                <div class="col-md-6">
                                    <?= view($input, ['name' => 'compare_at_price', 'label' => lang('Catalog.fields.compare_at_price_gross'), 'value' => (string) ($form['compare_at_price'] ?? ''), 'errors' => $errors, 'suffix' => currency_symbol(), 'hint' => lang('Catalog.admin.variants.compareAtHint')], $plain); ?>
                                </div>
                                <div class="col-md-6">
                                    <?php if ($variant === null): ?>
                                        <?= view($input, ['name' => 'stock_on_hand', 'label' => lang('Catalog.fields.stock_on_hand'), 'value' => (string) ($form['stock_on_hand'] ?? ''), 'errors' => $errors, 'type' => 'number'], $plain); ?>
                                    <?php else: ?>
                                        <?php // Stock changes in the movements card, so every change is recorded ?>
                                        <div class="mb-3">
                                            <div class="form-label"><?= lang('Catalog.fields.stock_on_hand'); ?></div>
                                            <div class="form-control-plaintext"><span id="variant-stock-current"><?= esc((string) $variant->stock_on_hand); ?></span></div>
                                            <small class="form-hint"><a href="#stock-movements"><?= lang('Catalog.stock.currentHint'); ?></a></small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6">
                                    <?= view($input, ['name' => 'track_stock', 'label' => lang('Catalog.admin.fields.track_stock'), 'value' => (string) ($form['track_stock'] ?? '0'), 'errors' => $errors, 'type' => 'checkbox'], $plain); ?>
                                    <?= view($input, ['name' => 'allow_backorder', 'label' => lang('Catalog.admin.fields.allow_backorder'), 'value' => (string) ($form['allow_backorder'] ?? '0'), 'errors' => $errors, 'type' => 'checkbox'], $plain); ?>
                                </div>
                            </div>
                            <details class="form-advanced"<?= $madeToOrder || $advancedErrors !== [] ? ' open' : ''; ?>>
                                <summary><?= lang('Catalog.admin.advanced.title'); ?> <span class="text-secondary small fw-normal"><?= lang('Catalog.admin.advanced.hint'); ?></span></summary>
                                <div class="form-advanced-body">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <?= view($input, ['name' => 'sku', 'label' => lang('Catalog.fields.sku'), 'value' => (string) ($form['sku'] ?? ''), 'errors' => $errors, 'required' => $variant !== null, 'hint' => $variant === null ? lang('Catalog.admin.variants.skuHint') : null], $plain); ?>
                                        </div>
                                        <div class="col-md-6">
                                            <?= view($input, ['name' => 'gtin', 'label' => lang('Catalog.fields.gtin'), 'value' => (string) ($form['gtin'] ?? ''), 'errors' => $errors, 'hint' => lang('Catalog.admin.gtinHint')], $plain); ?>
                                        </div>
                                        <div class="col-md-6">
                                            <?= view($input, ['name' => 'weight_g', 'label' => lang('Catalog.fields.weight_g'), 'value' => (string) ($form['weight_g'] ?? ''), 'errors' => $errors, 'type' => 'number'], $plain); ?>
                                        </div>
                                        <div class="col-md-6">
                                            <?= view($input, ['name' => 'position', 'label' => lang('Catalog.fields.position'), 'value' => (string) ($form['position'] ?? ''), 'errors' => $errors, 'type' => 'number'], $plain); ?>
                                        </div>
                                        <div class="col-md-6">
                                            <?= view($input, ['name' => 'availability', 'label' => lang('Catalog.fields.availability'), 'value' => (string) ($form['availability'] ?? 'in_stock'), 'errors' => $errors, 'type' => 'select', 'choices' => $availability, 'hint' => lang('Catalog.availability.hint')], $plain); ?>
                                        </div>
                                        <div class="col-md-6">
                                            <?= view($input, ['name' => 'lead_time_days', 'label' => lang('Catalog.fields.lead_time_days'), 'value' => (string) ($form['lead_time_days'] ?? ''), 'errors' => $errors, 'type' => 'number', 'hint' => lang('Catalog.availability.leadTimeHint')], $plain); ?>
                                        </div>
                                    </div>
                                    <div class="mb-3" x-data="tierRows">
                                        <div class="form-label"><?= lang('Catalog.tiers.title'); ?></div>
                                        <p class="text-secondary small"><?= lang('Catalog.tiers.hint', ['currency' => currency_symbol()]); ?></p>
                                        <?php if (isset($errors['tiers'])): ?>
                                            <div class="alert alert-danger"><?= esc($errors['tiers']); ?></div>
                                        <?php endif; ?>
                                        <div class="tier-rows" x-ref="rows">
                                            <?php foreach ([...$tierRows, ...array_fill(0, $spare, ['min' => '', 'price' => ''])] as $index => $row): ?>
                                                <?= view('IgniterShop\Catalog\Views\Admin\variants\_tier_row', ['index' => $index, 'row' => $row, 'errors' => $errors], $plain); ?>
                                            <?php endforeach; ?>
                                        </div>
                                        <template x-ref="template"><?= view('IgniterShop\Catalog\Views\Admin\variants\_tier_row', ['index' => '__INDEX__', 'row' => ['min' => '', 'price' => ''], 'errors' => []], $plain); ?></template>
                                        <button type="button" class="btn btn-sm mt-2" x-on:click="add()" hidden x-bind:hidden="false"><?= icon('plus'); ?><?= lang('Catalog.tiers.add'); ?></button>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                    <?php if ($options !== []): ?>
                        <div class="card mb-3">
                            <div class="card-header"><h3 class="card-title"><?= lang('Catalog.admin.options.title'); ?></h3></div>
                            <div class="card-body">
                                <div class="row">
                                    <?php foreach ($options as $option): ?>
                                        <div class="col-md-6">
                                            <?= view($input, [
                                                'name'    => 'options.' . $option['id'],
                                                'label'   => $option['name'],
                                                'value'   => (string) ($form['options'][$option['id']] ?? ''),
                                                'errors'  => $errors,
                                                'type'    => 'select',
                                                'choices' => $option['values'],
                                                'empty'   => lang('Catalog.admin.variants.noOptionValue'),
                                            ], $plain); ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><?= lang('Catalog.admin.save'); ?></button>
                        <a href="<?= url_to('admin-catalog-product-edit', $product->id); ?>" class="btn btn-link"><?= lang('Catalog.admin.cancel'); ?></a>
                    </div>
                </form>
            </div>
            <?php if ($variant !== null): ?>
                <div class="col-lg-4">
                    <?php if ($stockCard !== null): ?>
                        <?= view('IgniterShop\Catalog\Views\Admin\variants\_stock_card', $stockCard, $plain); ?>
                    <?php endif; ?>
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title"><?= lang('Catalog.admin.priceHistory.title'); ?></h3></div>
                        <div class="card-body">
                            <div class="datagrid mb-3">
                                <div class="datagrid-item">
                                    <div class="datagrid-title"><?= lang('Catalog.admin.variants.lowestPrice'); ?></div>
                                    <div class="datagrid-content"><?= $lowestPrice === '' ? '—' : esc($lowestPrice); ?></div>
                                </div>
                            </div>
                            <p class="text-secondary small"><?= lang('Catalog.admin.variants.lowestPriceHint'); ?></p>
                        </div>
                        <div class="table-responsive">
                        <table class="table card-table">
                            <tbody>
                            <?php foreach ($priceHistory as $entry): ?>
                                <tr>
                                    <td><?= esc($entry['validFrom']); ?></td>
                                    <td class="text-end"><?= esc($entry['price']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
