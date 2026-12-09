<?php

use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\ViewModels\ProductPriceCard;

/**
 * @var Product                    $product
 * @var string                     $name
 * @var bool                       $isArchived
 * @var array<string, mixed>       $form
 * @var array<string, string>      $errors
 * @var list<string>               $locales
 * @var array<string, string>      $statuses
 * @var array<int, string>         $taxClasses
 * @var list<array{id: int, name: string, depth: int, path: string}> $categories tree order
 * @var list<array<string, mixed>> $variants
 * @var list<array<string, string>> $priceHistory
 * @var list<array<string, mixed>> $stockMoves   the latest stock movements of its variants (StockMovementRows)
 * @var list<array<string, mixed>> $images
 * @var array<int, string>         $variantChoices
 * @var string                     $imageLimits
 * @var list<array<string, mixed>> $documents
 * @var string                     $documentLimits
 * @var string                     $documentAccept accepted types for the file inputs
 * @var string                     $activeTab   the tab to open: after an action on images or variants, or details with errors
 * @var ProductPriceCard           $priceCard   the "Price and stock" card of the Details tab
 * @var string                     $extensionFields  fields of the product extensions (Config\Catalog::$productExtensions), HTML
 * @var bool                       $advancedHasError one of the fields in the "Advanced" block is invalid
 */
$input    = 'IgniterShop\Catalog\Views\Admin\partials\input';
$plain    = ['saveData' => false];
$selected = array_map(strval(...), (array) ($form['categories'] ?? []));
$primary  = (string) ($form['primary_category'] ?? ($selected[0] ?? ''));
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $name; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-catalog-products'); ?>"><?= lang('Catalog.admin.products.title'); ?></a></div>
                <h2 class="page-title"><?= esc($name); ?></h2>
                <?= slot('catalog.admin.product', ['productId' => $product->id]); ?>
            </div>
            <div class="col-auto ms-auto d-flex gap-2">
                <form method="post" action="<?= url_to('admin-catalog-product-duplicate', $product->id); ?>">
                    <?= csrf_field(); ?>
                    <button type="submit" class="btn"><?= icon('copy'); ?><?= lang('Catalog.admin.productTools.duplicate'); ?></button>
                </form>
                <?php if ($isArchived): ?>
                    <form method="post" action="<?= url_to('admin-catalog-product-restore', $product->id); ?>">
                        <?= csrf_field(); ?>
                        <button type="submit" class="btn"><?= lang('Catalog.admin.products.restore'); ?></button>
                    </form>
                <?php else: ?>
                    <form method="post" action="<?= url_to('admin-catalog-product-archive', $product->id); ?>"
                          hx-boost="true" hx-confirm="<?= esc(lang('Catalog.admin.products.archiveConfirm'), 'attr'); ?>">
                        <?= csrf_field(); ?>
                        <button type="submit" class="btn btn-outline-danger"><?= lang('Catalog.admin.products.archive'); ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($isArchived): ?>
            <div class="alert alert-warning" role="alert"><?= lang('Catalog.admin.products.isArchived'); ?></div>
        <?php endif; ?>
        <?= view('IgniterShop\Catalog\Views\Admin\partials\errors', ['errors' => $errors], $plain); ?>
        <?php
        $tabs = [
            'details'       => ['label' => lang('Catalog.admin.products.tabs.details'), 'icon' => 'file-text', 'count' => null],
            'images'        => ['label' => lang('Catalog.images.title'), 'icon' => 'photo', 'count' => count($images)],
            'documents'     => ['label' => lang('Catalog.documents.title'), 'icon' => 'files', 'count' => count($documents)],
            'variants'      => ['label' => lang('Catalog.admin.variants.title'), 'icon' => 'versions', 'count' => count($variants)],
            'price-history' => ['label' => lang('Catalog.admin.priceHistory.title'), 'icon' => 'chart-line', 'count' => null],
        ];
        ?>
        <div x-data="pageTabs" data-active="<?= esc($activeTab, 'attr'); ?>">
        <ul class="nav nav-tabs mb-3 page-tabs" role="tablist" hidden x-bind:hidden="false" x-on:keydown="navigate">
            <?php foreach ($tabs as $id => $tab): ?>
                <li class="nav-item" role="presentation">
                    <a href="#<?= $id; ?>" class="nav-link" role="tab" id="tab-<?= $id; ?>" aria-controls="<?= $id; ?>"
                       x-bind:class="{ active: isActive('<?= $id; ?>') }" x-bind:aria-selected="isActive('<?= $id; ?>')" x-bind:tabindex="tabIndex('<?= $id; ?>')" x-on:click.prevent="show('<?= $id; ?>')">
                        <?= icon($tab['icon']); ?><?= esc($tab['label']); ?>
                        <?php if ($tab['count'] !== null): ?>
                            <span class="badge bg-secondary-lt ms-2"><?= $tab['count']; ?></span>
                        <?php endif; ?>
                        <?php if ($id === 'details' && $errors !== []): ?>
                            <span class="badge bg-danger badge-dot ms-2"></span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <section id="details" data-tab-panel role="tabpanel" aria-labelledby="tab-details" x-show="isActive('details')">
        <?php if ($priceCard->single() !== null): ?>
            <?= view('IgniterShop\Catalog\Views\Admin\products\_price_card_forms', ['productId' => (int) $product->id, 'variant' => $priceCard->single()], $plain); ?>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-catalog-product-update', $product->id); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row">
                <div class="col-lg-8">
                    <?= view('IgniterShop\Catalog\Views\Admin\partials\translations', [
                        'locales' => $locales,
                        'form'    => $form,
                        'errors'  => $errors,
                        'fields'  => [
                            'name'              => 'text',
                            'badge'             => 'text',
                            'slug'              => 'text',
                            'short_description' => 'textarea',
                            'description'       => 'richtext',
                            'specs'             => 'textarea',
                            'safety_info'       => 'textarea',
                            'care_instructions' => 'textarea',
                            'meta_title'        => 'text',
                            'meta_description'  => 'textarea',
                        ],
                        'seo' => ['kind' => 'product'],
                        'placeholders' => ['name' => lang('Catalog.placeholders.productName'), 'badge' => lang('Catalog.placeholders.badge')],
                        'advanced' => ['badge', 'slug', 'safety_info', 'care_instructions'],
                    ], $plain); ?>
                </div>
                <div class="col-lg-4">
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title"><?= lang('Catalog.admin.products.settings'); ?></h3></div>
                        <div class="card-body">
                            <?= view($input, ['name' => 'status', 'label' => lang('Catalog.fields.status'), 'value' => (string) ($form['status'] ?? ''), 'errors' => $errors, 'type' => 'select', 'choices' => $statuses, 'required' => true], $plain); ?>
                            <details class="form-advanced"<?= $advancedHasError ? ' open' : ''; ?>>
                                <summary><?= lang('Catalog.admin.advanced.title'); ?></summary>
                                <div class="form-advanced-body">
                                    <?= view($input, ['name' => 'tax_class_id', 'label' => lang('Catalog.fields.tax_class'), 'value' => (string) ($form['tax_class_id'] ?? ''), 'errors' => $errors, 'type' => 'select', 'choices' => $taxClasses, 'required' => true], $plain); ?>
                                    <?= view($input, ['name' => 'is_made_to_measure', 'label' => lang('Catalog.fields.is_made_to_measure'), 'value' => (string) ($form['is_made_to_measure'] ?? '0'), 'errors' => $errors, 'type' => 'checkbox', 'hint' => lang('Catalog.admin.products.madeToMeasureHint')], $plain); ?>
                                    <?= $extensionFields; ?>
                                </div>
                            </details>
                        </div>
                    </div>
                    <?= view('IgniterShop\Catalog\Views\Admin\products\_price_card', ['card' => $priceCard, 'form' => $priceCard->formValues(), 'errors' => []], $plain); ?>
                    <div class="card mb-3 category-picker" x-data="categoryPicker">
                        <div class="card-header">
                            <h3 class="card-title"><?= lang('Catalog.admin.categories.title'); ?></h3>
                            <span class="card-subtitle ms-2" x-text="countLabel" data-label="<?= esc(lang('Catalog.admin.products.categoriesChosen'), 'attr'); ?>" hidden x-bind:hidden="false"></span>
                        </div>
                        <div class="card-body">
                            <input type="hidden" name="categories[]" value="">
                            <?php if ($categories === []): ?>
                                <p class="text-secondary mb-0"><?= lang('Catalog.admin.categories.empty'); ?></p>
                            <?php else: ?>
                                <div class="d-flex gap-2 mb-2" hidden x-bind:hidden="false">
                                    <input type="search" class="form-control form-control-sm" x-on:input="filter($event)"
                                           placeholder="<?= esc(lang('Catalog.admin.categories.search'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.categories.search'), 'attr'); ?>">
                                    <label class="form-check form-switch m-0 text-nowrap small align-self-center">
                                        <input class="form-check-input" type="checkbox" x-on:change="onlyChosen($event)">
                                        <span class="form-check-label"><?= lang('Catalog.admin.products.onlyChosen'); ?></span>
                                    </label>
                                </div>
                                <div class="category-picker-list">
                                    <?php foreach ($categories as $row): ?>
                                        <?php $id = (string) $row['id']; ?>
                                        <div class="category-pick category-pick-depth-<?= $row['depth']; ?> d-flex align-items-center gap-2" data-path="<?= esc($row['path'], 'attr'); ?>">
                                            <label class="form-check flex-fill mb-1">
                                                <input class="form-check-input" type="checkbox" name="categories[]" value="<?= esc($id, 'attr'); ?>" x-on:change="count()"<?= in_array($id, $selected, true) ? ' checked' : ''; ?>>
                                                <span class="form-check-label" title="<?= esc($row['path'], 'attr'); ?>"><?= esc($row['name']); ?></span>
                                            </label>
                                            <label class="category-primary form-check form-check-inline m-0" title="<?= esc(lang('Catalog.admin.products.primaryCategoryHint'), 'attr'); ?>">
                                                <input class="form-check-input" type="radio" name="primary_category" value="<?= esc($id, 'attr'); ?>"<?= $id === $primary ? ' checked' : ''; ?>>
                                                <span class="form-check-label small text-secondary"><?= lang('Catalog.admin.products.primaryCategory'); ?></span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                    <p class="text-secondary small mb-0" x-ref="noMatch" hidden><?= lang('Catalog.admin.categories.noMatch'); ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= lang('Catalog.admin.save'); ?></button>
                <a href="<?= url_to('admin-catalog-products'); ?>" class="btn btn-link"><?= lang('Catalog.admin.cancel'); ?></a>
            </div>
        </form>
        </section>

        <section id="images" data-tab-panel role="tabpanel" aria-labelledby="tab-images" x-show="isActive('images')">
        <div class="card mb-3 product-images" x-data="productImages"
             data-upload-url="<?= url_to('admin-catalog-product-images-upload', $product->id); ?>"
             data-csrf-name="<?= esc(csrf_token(), 'attr'); ?>"
             data-max-side="2560"
             data-unsupported="<?= esc(lang('Catalog.images.unsupported'), 'attr'); ?>"
             data-failed="<?= esc(lang('Catalog.images.failed'), 'attr'); ?>">
            <div class="card-header"><h3 class="card-title"><?= lang('Catalog.images.title'); ?></h3></div>
            <div class="card-body">
                <?php // With JavaScript: drop, pick, paste or take a photo, with previews and progress ?>
                <div class="image-drop" hidden x-bind:hidden="false" x-bind:class="{ 'is-over': over }"
                     x-on:dragover.prevent="dragOver()" x-on:dragleave="dragLeave()" x-on:drop.prevent="drop($event)">
                    <span class="image-drop-icon"><?= icon('photo-up'); ?></span>
                    <p class="mb-1 fw-medium"><?= lang('Catalog.images.dropTitle'); ?></p>
                    <p class="text-secondary small mb-3"><?= lang('Catalog.images.dropHint'); ?></p>
                    <div class="btn-list justify-content-center">
                        <label class="btn btn-primary">
                            <?= icon('upload'); ?><?= lang('Catalog.images.choose'); ?>
                            <input type="file" class="visually-hidden" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" multiple x-on:change="pick($event)">
                        </label>
                        <label class="btn image-drop-camera">
                            <?= icon('camera'); ?><?= lang('Catalog.images.camera'); ?>
                            <input type="file" class="visually-hidden" accept="image/*" capture="environment" x-on:change="pick($event)">
                        </label>
                    </div>
                    <small class="form-hint mt-3 d-block"><?= esc($imageLimits); ?></small>
                </div>
                <?php // Without JavaScript: the plain upload form ?>
                <form method="post" action="<?= url_to('admin-catalog-product-images-upload', $product->id); ?>" enctype="multipart/form-data" class="row g-2 align-items-end" x-bind:hidden="true">
                    <?= csrf_field(); ?>
                    <div class="col-md-9">
                        <label class="form-label required" for="images-upload"><?= lang('Catalog.images.files'); ?></label>
                        <input type="file" class="form-control" id="images-upload" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required aria-describedby="images-upload-hint">
                        <small class="form-hint" id="images-upload-hint"><?= esc($imageLimits); ?></small>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary w-100"><?= lang('Catalog.images.upload'); ?></button>
                    </div>
                </form>

                <ul class="image-queue" x-show="queue.length > 0">
                    <template x-for="item in queue" x-bind:key="item.key">
                        <li class="image-queue-item" x-bind:class="{ 'has-error': item.error !== '' }">
                            <img x-bind:src="item.preview" alt="">
                            <div class="image-queue-body">
                                <div class="text-truncate small" x-text="item.name"></div>
                                <progress class="language-progress" max="100" x-bind:value="item.progress" x-show="item.error === ''"></progress>
                                <div class="text-danger small" x-show="item.error !== ''" x-text="item.error"></div>
                            </div>
                            <button type="button" class="btn btn-sm" x-show="item.error !== ''" x-on:click="retry(item)"><?= lang('Catalog.images.retry'); ?></button>
                            <button type="button" class="btn btn-ghost-secondary btn-icon btn-sm" x-show="item.error !== ''" x-on:click="dismiss(item)" aria-label="<?= esc(lang('Catalog.images.dismiss'), 'attr'); ?>"><?= icon('x'); ?></button>
                        </li>
                    </template>
                </ul>

                <form method="post" action="<?= url_to('admin-catalog-product-images-order', $product->id); ?>" x-ref="orderForm" hidden
                      hx-post="<?= url_to('admin-catalog-product-images-order', $product->id); ?>" hx-swap="none">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="order" x-ref="order">
                </form>
                <p class="text-secondary mb-0 mt-3" x-ref="empty"<?= $images === [] ? '' : ' hidden'; ?>><?= lang('Catalog.images.empty'); ?></p>
                <ul class="image-grid" x-ref="grid" x-sort="saveOrder()" x-sort:config="sortOptions">
                    <?php foreach ($images as $image): ?>
                        <?= view('IgniterShop\Catalog\Views\Admin\products\_image_card', ['product' => (int) $product->id, 'image' => $image, 'variantChoices' => $variantChoices], $plain); ?>
                    <?php endforeach; ?>
                </ul>
                <p class="text-secondary small mt-2 mb-0"><?= icon('info-circle'); ?> <?= lang('Catalog.images.gridHint'); ?></p>
            </div>
        </div>
        </section>

        <section id="documents" data-tab-panel role="tabpanel" aria-labelledby="tab-documents" x-show="isActive('documents')">
        <div class="card mb-3" x-data="productDocuments"
             data-upload-url="<?= url_to('admin-catalog-product-documents-upload', $product->id); ?>"
             data-csrf-name="<?= esc(csrf_token(), 'attr'); ?>"
             data-failed="<?= esc(lang('Catalog.documents.failed'), 'attr'); ?>">
            <div class="card-header"><h3 class="card-title"><?= lang('Catalog.documents.title'); ?></h3></div>
            <div class="card-body">
                <?php // With JavaScript: drop or pick files, sent one by one with progress ?>
                <div class="image-drop" hidden x-bind:hidden="false" x-bind:class="{ 'is-over': over }"
                     x-on:dragover.prevent="dragOver()" x-on:dragleave="dragLeave()" x-on:drop.prevent="drop($event)">
                    <span class="image-drop-icon"><?= icon('file-upload'); ?></span>
                    <p class="mb-1 fw-medium"><?= lang('Catalog.documents.dropTitle'); ?></p>
                    <p class="text-secondary small mb-3"><?= lang('Catalog.documents.dropHint'); ?></p>
                    <div class="btn-list justify-content-center align-items-center">
                        <label class="btn btn-primary">
                            <?= icon('upload'); ?><?= lang('Catalog.documents.choose'); ?>
                            <input type="file" class="visually-hidden" accept="<?= esc($documentAccept, 'attr'); ?>" multiple x-on:change="pick($event)">
                        </label>
                        <label class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" x-model="publicByDefault">
                            <span class="form-check-label"><?= lang('Catalog.documents.uploadPublic'); ?></span>
                        </label>
                    </div>
                    <small class="form-hint mt-3 d-block"><?= esc($documentLimits); ?></small>
                </div>
                <?php // Without JavaScript: the plain upload form ?>
                <form method="post" action="<?= url_to('admin-catalog-product-documents-upload', $product->id); ?>" enctype="multipart/form-data" class="row g-2 align-items-end" x-bind:hidden="true">
                    <?= csrf_field(); ?>
                    <div class="col-md-7">
                        <label class="form-label required" for="documents-upload"><?= lang('Catalog.documents.files'); ?></label>
                        <input type="file" class="form-control" id="documents-upload" name="documents[]" accept="<?= esc($documentAccept, 'attr'); ?>" multiple required aria-describedby="documents-upload-hint">
                        <small class="form-hint" id="documents-upload-hint"><?= esc($documentLimits); ?></small>
                    </div>
                    <div class="col-md-2">
                        <label class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_public" value="1" checked>
                            <span class="form-check-label"><?= lang('Catalog.documents.public'); ?></span>
                        </label>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary w-100"><?= lang('Catalog.documents.upload'); ?></button>
                    </div>
                </form>

                <ul class="image-queue" x-show="queue.length > 0">
                    <template x-for="item in queue" x-bind:key="item.key">
                        <li class="image-queue-item" x-bind:class="{ 'has-error': item.error !== '' }">
                            <span class="document-queue-icon"><?= icon('file'); ?></span>
                            <div class="image-queue-body">
                                <div class="text-truncate small" x-text="item.name"></div>
                                <progress class="language-progress" max="100" x-bind:value="item.progress" x-show="item.error === ''"></progress>
                                <div class="text-danger small" x-show="item.error !== ''" x-text="item.error"></div>
                            </div>
                            <button type="button" class="btn btn-sm" x-show="item.error !== ''" x-on:click="retry(item)"><?= lang('Catalog.images.retry'); ?></button>
                            <button type="button" class="btn btn-ghost-secondary btn-icon btn-sm" x-show="item.error !== ''" x-on:click="dismiss(item)" aria-label="<?= esc(lang('Catalog.images.dismiss'), 'attr'); ?>"><?= icon('x'); ?></button>
                        </li>
                    </template>
                </ul>

                <form method="post" action="<?= url_to('admin-catalog-product-documents-order', $product->id); ?>" x-ref="orderForm" hidden
                      hx-post="<?= url_to('admin-catalog-product-documents-order', $product->id); ?>" hx-swap="none">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="order" x-ref="order">
                </form>
                <p class="text-secondary mb-0 mt-3" x-ref="empty"<?= $documents === [] ? '' : ' hidden'; ?>><?= lang('Catalog.documents.empty'); ?></p>
                <ul class="document-list" x-ref="list" x-sort="saveOrder()" x-sort:config="sortOptions">
                    <?php foreach ($documents as $document): ?>
                        <?= view('IgniterShop\Catalog\Views\Admin\products\_document_row', ['product' => (int) $product->id, 'document' => $document], $plain); ?>
                    <?php endforeach; ?>
                </ul>
                <p class="text-secondary small mt-2 mb-0"><?= icon('info-circle'); ?> <?= lang('Catalog.documents.listHint'); ?></p>
            </div>
        </div>
        </section>

        <section id="variants" data-tab-panel role="tabpanel" aria-labelledby="tab-variants" x-show="isActive('variants')">
        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title"><?= lang('Catalog.admin.variants.title'); ?></h3>
                <div class="card-actions">
                    <a href="<?= url_to('admin-catalog-variant-new', $product->id); ?>" class="btn btn-primary btn-sm"><?= lang('Catalog.admin.variants.new'); ?></a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                    <tr>
                        <th><?= lang('Catalog.fields.skuColumn'); ?></th>
                        <th><?= lang('Catalog.admin.options.title'); ?></th>
                        <th class="text-end"><?= lang('Catalog.fields.price_gross'); ?></th>
                        <th class="text-end"><?= lang('Catalog.fields.compare_at_price_gross'); ?></th>
                        <th class="text-end"><?= lang('Catalog.admin.variants.lowestPrice'); ?></th>
                        <th class="text-end"><?= lang('Catalog.fields.stock_on_hand'); ?></th>
                        <th><span class="visually-hidden"><?= lang('App.admin.actions'); ?></span></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($variants as $variant): ?>
                        <tr>
                            <td>
                                <code><?= esc($variant['sku']); ?></code>
                                <?php if ($variant['isDefault']): ?>
                                    <span class="badge ms-1"><?= lang('Catalog.admin.variants.default'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= esc($variant['options']); ?></td>
                            <td class="text-end"><?= esc($variant['price']); ?></td>
                            <td class="text-end"><?= esc($variant['compareAtPrice']); ?></td>
                            <td class="text-end"><?= esc($variant['lowestPrice']); ?></td>
                            <td class="text-end">
                                <?= $variant['trackStock'] ? esc((string) $variant['stock']) : lang('Catalog.admin.variants.notTracked'); ?>
                                <?php if ($variant['madeToOrder']): ?>
                                    <span class="badge bg-azure-lt ms-1"><?= lang('Catalog.availability.badge'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="<?= url_to('admin-catalog-variant-edit', $product->id, $variant['id']); ?>" class="btn btn-sm"><?= lang('Catalog.admin.edit'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer text-secondary small"><?= lang('Catalog.admin.variants.lowestPriceHint'); ?></div>
        </div>
        <div class="card mb-3" data-stock-summary>
            <div class="card-header">
                <h3 class="card-title"><?= lang('Catalog.stock.summary'); ?></h3>
                <div class="card-actions">
                    <a href="<?= url_to('admin-catalog-stock'); ?>" class="btn btn-sm"><?= lang('Catalog.stock.title'); ?></a>
                </div>
            </div>
            <?php if ($stockMoves === []): ?>
                <div class="card-body text-secondary"><?= lang('Catalog.stock.noMovements'); ?></div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Catalog.stock.date'); ?></th>
                            <th><?= lang('Catalog.fields.skuColumn'); ?></th>
                            <th class="text-end"><?= lang('Catalog.stock.change'); ?></th>
                            <th class="text-end"><?= lang('Catalog.stock.after'); ?></th>
                            <th><?= lang('Catalog.stock.reason'); ?></th>
                            <th><?= lang('Catalog.stock.user'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($stockMoves as $move): ?>
                            <tr>
                                <td class="text-nowrap"><?= esc($move['date']); ?></td>
                                <td><code><?= esc($move['sku']); ?></code></td>
                                <td class="text-end <?= $move['increase'] ? 'text-success' : 'text-danger'; ?>"><?= esc($move['change']); ?></td>
                                <td class="text-end"><?= esc((string) $move['after']); ?></td>
                                <td>
                                    <?= esc($move['reason']); ?>
                                    <?php if ($move['reference'] !== ''): ?>
                                        <?php if ($move['referenceUrl'] !== null): ?>
                                            <a href="<?= esc($move['referenceUrl'], 'attr'); ?>" class="ms-1"><?= esc($move['reference']); ?></a>
                                        <?php else: ?>
                                            <span class="ms-1"><?= esc($move['reference']); ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-secondary"><?= esc($move['user']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        </section>

        <section id="price-history" data-tab-panel role="tabpanel" aria-labelledby="tab-price-history" x-show="isActive('price-history')">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title"><?= lang('Catalog.admin.priceHistory.title'); ?></h3></div>
            <?php if ($priceHistory === []): ?>
                <div class="card-body text-secondary"><?= lang('Catalog.admin.priceHistory.empty'); ?></div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Catalog.admin.priceHistory.validFrom'); ?></th>
                            <th><?= lang('Catalog.fields.skuColumn'); ?></th>
                            <th class="text-end"><?= lang('Catalog.fields.price_gross'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($priceHistory as $entry): ?>
                            <tr>
                                <td><?= esc($entry['validFrom']); ?></td>
                                <td><code><?= esc($entry['sku']); ?></code></td>
                                <td class="text-end"><?= esc($entry['price']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        </section>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
