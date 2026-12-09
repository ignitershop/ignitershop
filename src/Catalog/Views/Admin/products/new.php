<?php

/**
 * @var array<string, mixed>  $form
 * @var array<string, string> $errors
 * @var list<string>          $locales
 * @var array<string, string> $statuses
 * @var array<int, string>    $taxClasses
 */
$input = 'IgniterShop\Catalog\Views\Admin\partials\input';
$plain = ['saveData' => false];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Catalog.admin.products.new'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-catalog-products'); ?>"><?= lang('Catalog.admin.products.title'); ?></a></div>
                <h2 class="page-title"><?= lang('Catalog.admin.products.new'); ?></h2>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?= view('IgniterShop\Catalog\Views\Admin\partials\errors', ['errors' => $errors], $plain); ?>
        <form method="post" action="<?= url_to('admin-catalog-product-create'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row">
                <div class="col-lg-6">
                    <?= view('IgniterShop\Catalog\Views\Admin\partials\translations', [
                        'locales' => $locales,
                        'form'    => $form,
                        'errors'  => $errors,
                        'fields'  => ['name' => 'text', 'slug' => 'text'],
                        'placeholders' => ['name' => lang('Catalog.placeholders.productName')],
                        'advanced' => ['slug'],
                    ], $plain); ?>
                </div>
                <div class="col-lg-6">
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title"><?= lang('Catalog.admin.products.settings'); ?></h3></div>
                        <div class="card-body">
                            <?= view($input, ['name' => 'status', 'label' => lang('Catalog.fields.status'), 'value' => (string) ($form['status'] ?? ''), 'errors' => $errors, 'type' => 'select', 'choices' => $statuses, 'required' => true], $plain); ?>
                            <details class="form-advanced"<?= isset($errors['tax_class_id']) ? ' open' : ''; ?>>
                                <summary><?= lang('Catalog.admin.advanced.title'); ?></summary>
                                <div class="form-advanced-body">
                                    <?= view($input, ['name' => 'tax_class_id', 'label' => lang('Catalog.fields.tax_class'), 'value' => (string) ($form['tax_class_id'] ?? ''), 'errors' => $errors, 'type' => 'select', 'choices' => $taxClasses, 'required' => true], $plain); ?>
                                </div>
                            </details>
                        </div>
                    </div>
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title"><?= lang('Catalog.admin.products.priceAndStock'); ?></h3></div>
                        <div class="card-body">
                            <?= view($input, ['name' => 'variant.price', 'label' => lang('Catalog.fields.price_gross'), 'value' => (string) ($form['variant']['price'] ?? ''), 'errors' => $errors, 'required' => true, 'suffix' => currency_symbol(), 'hint' => lang('Catalog.admin.priceHint')], $plain); ?>
                            <?= view($input, ['name' => 'variant.stock_on_hand', 'label' => lang('Catalog.fields.stock_on_hand'), 'value' => (string) ($form['variant']['stock_on_hand'] ?? ''), 'errors' => $errors, 'type' => 'number'], $plain); ?>
                            <details class="form-advanced"<?= isset($errors['variant.sku']) ? ' open' : ''; ?>>
                                <summary><?= lang('Catalog.admin.advanced.title'); ?></summary>
                                <div class="form-advanced-body">
                                    <?= view($input, ['name' => 'variant.sku', 'label' => lang('Catalog.fields.sku'), 'value' => (string) ($form['variant']['sku'] ?? ''), 'errors' => $errors, 'hint' => lang('Catalog.admin.products.skuHint')], $plain); ?>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= lang('Catalog.admin.products.create'); ?></button>
                <a href="<?= url_to('admin-catalog-products'); ?>" class="btn btn-link"><?= lang('Catalog.admin.cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
