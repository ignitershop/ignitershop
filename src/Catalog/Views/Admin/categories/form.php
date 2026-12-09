<?php

use IgniterShop\Catalog\Entities\Category;

/**
 * @var Category|null         $category
 * @var string                $name
 * @var array<string, mixed>  $form
 * @var array<string, string> $errors
 * @var list<string>          $locales
 * @var array<int, string>    $parents
 * @var list<array<string, mixed>> $placement
 * @var string|null                $image     URL of the current image's preview
 * @var string                $action
 * @var bool                  $canDelete
 */
$input = 'IgniterShop\Catalog\Views\Admin\partials\input';
$plain = ['saveData' => false];
$title = $category === null ? lang('Catalog.admin.categories.new') : $name;
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $title; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-catalog-categories'); ?>"><?= lang('Catalog.admin.categories.title'); ?></a></div>
                <h2 class="page-title"><?= esc($title); ?></h2>
            </div>
            <?php if ($category !== null): ?>
                <div class="col-auto ms-auto">
                    <?php if ($canDelete): ?>
                        <form method="post" action="<?= url_to('admin-catalog-category-delete', $category->id); ?>"
                              hx-boost="true" hx-confirm="<?= esc(lang('Catalog.admin.categories.deleteConfirm'), 'attr'); ?>">
                            <?= csrf_field(); ?>
                            <button type="submit" class="btn btn-outline-danger"><?= lang('Catalog.admin.delete'); ?></button>
                        </form>
                    <?php else: ?>
                        <span class="text-secondary"><?= lang('Catalog.admin.categories.hasChildren'); ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?= view('IgniterShop\Catalog\Views\Admin\partials\errors', ['errors' => $errors], $plain); ?>
        <form method="post" action="<?= esc($action, 'attr'); ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field(); ?>
            <div class="row">
                <div class="col-lg-8">
                    <?= view('IgniterShop\Catalog\Views\Admin\partials\translations', [
                        'locales' => $locales,
                        'form'    => $form,
                        'errors'  => $errors,
                        'fields'  => [
                            'name'             => 'text',
                            'slug'             => 'text',
                            'description'      => 'richtext',
                            'meta_title'       => 'text',
                            'meta_description' => 'textarea',
                        ],
                        'seo' => ['kind' => 'category'],
                        'advanced' => ['slug'],
                    ], $plain); ?>
                </div>
                <div class="col-lg-4">
                    <div class="card mb-3">
                        <div class="card-body">
                            <?php // With JavaScript the category is placed by dragging it in a tree; the select is the fallback ?>
                            <div class="category-placement" x-data="categoryPlacement" hidden x-bind:hidden="false">
                                <label class="form-label"><?= lang('Catalog.admin.categories.placement'); ?></label>
                                <p class="form-hint mt-0 mb-2"><?= lang('Catalog.admin.categories.placementHint'); ?></p>
                                <input type="hidden" name="parent_id" value="<?= esc((string) ($form['parent_id'] ?? ''), 'attr'); ?>" x-ref="parent" disabled x-bind:disabled="false">
                                <input type="hidden" name="position" value="<?= esc((string) ($form['position'] ?? ''), 'attr'); ?>" x-ref="position" disabled x-bind:disabled="false">
                                <div class="category-placement-tree">
                                    <?= view('IgniterShop\Catalog\Views\Admin\categories\_placement', ['nodes' => $placement, 'parentId' => null, 'label' => $category === null ? lang('Catalog.admin.categories.thisCategory') : $name], $plain); ?>
                                </div>
                            </div>
                            <fieldset class="category-parent-select" x-data x-bind:disabled="true" x-bind:hidden="true">
                                <?= view($input, ['name' => 'parent_id', 'label' => lang('Catalog.fields.parent'), 'value' => (string) ($form['parent_id'] ?? ''), 'errors' => $errors, 'type' => 'select', 'choices' => $parents, 'empty' => lang('Catalog.admin.categories.noParent'), 'hint' => lang('Catalog.admin.categories.parentHint')], $plain); ?>
                            </fieldset>
                            <?= view($input, ['name' => 'is_active', 'label' => lang('Catalog.admin.fields.is_active'), 'value' => (string) ($form['is_active'] ?? '0'), 'errors' => $errors, 'type' => 'checkbox'], $plain); ?>
                            <details class="form-advanced"<?= ($form['is_business'] ?? '0') === '1' ? ' open' : ''; ?>>
                                <summary><?= lang('Catalog.admin.advanced.title'); ?></summary>
                                <div class="form-advanced-body">
                                    <?= view($input, ['name' => 'is_business', 'label' => lang('Catalog.admin.categories.isBusiness'), 'value' => (string) ($form['is_business'] ?? '0'), 'errors' => $errors, 'type' => 'checkbox', 'hint' => lang('Catalog.admin.categories.isBusinessHint')], $plain); ?>
                                </div>
                            </details>
                        </div>
                    </div>
                    <div class="card mb-3">
                        <div class="card-body">
                            <label class="form-label" for="category-image"><?= lang('Catalog.admin.categories.image'); ?></label>
                            <?php if ($image !== null): ?>
                                <a href="<?= esc($image, 'attr'); ?>" hx-boost="false" data-lightbox="category" class="d-inline-block"><img src="<?= esc($image, 'attr'); ?>" alt="" class="category-image-preview mb-2"></a>
                                <label class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="remove_image" value="1">
                                    <span class="form-check-label"><?= lang('Catalog.admin.categories.removeImage'); ?></span>
                                </label>
                            <?php endif; ?>
                            <input type="file" class="form-control<?= isset($errors['image']) ? ' is-invalid' : ''; ?>" id="category-image" name="image"<?= field_aria('category-image', true, isset($errors['image'])); ?> accept="image/jpeg,image/png,image/webp">
                            <?php if (isset($errors['image'])): ?>
                                <div class="invalid-feedback" id="category-image-error"><?= esc($errors['image']); ?></div>
                            <?php endif; ?>
                            <small class="form-hint" id="category-image-hint"><?= lang('Catalog.admin.categories.imageHint'); ?></small>
                        </div>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= lang('Catalog.admin.save'); ?></button>
                <a href="<?= url_to('admin-catalog-categories'); ?>" class="btn btn-link"><?= lang('Catalog.admin.cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
