<?php

use IgniterShop\Catalog\Entities\Option;
use IgniterShop\Catalog\Entities\OptionValue;

/**
 * @var Option                $option
 * @var string                $optionName
 * @var OptionValue|null      $value
 * @var array<string, mixed>  $form
 * @var array<string, string> $errors
 * @var list<string>          $locales
 * @var string                $action
 */
$input = 'IgniterShop\Catalog\Views\Admin\partials\input';
$plain = ['saveData' => false];
$title = $value === null ? lang('Catalog.admin.optionValues.new') : lang('Catalog.admin.optionValues.edit', [$value->code]);
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $title; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-catalog-option-edit', $option->id); ?>"><?= esc($optionName); ?></a></div>
        <h2 class="page-title"><?= esc($title); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?= view('IgniterShop\Catalog\Views\Admin\partials\errors', ['errors' => $errors], $plain); ?>
        <div class="row">
            <div class="col-lg-6">
                <form method="post" action="<?= esc($action, 'attr'); ?>" novalidate>
                    <?= csrf_field(); ?>
                    <div class="card mb-3">
                        <div class="card-body">
                            <?= view($input, ['name' => 'code', 'label' => lang('Catalog.fields.code'), 'value' => (string) ($form['code'] ?? ''), 'errors' => $errors, 'required' => true, 'hint' => lang('Catalog.admin.codeHint'), 'placeholder' => lang('Catalog.placeholders.valueCode')], $plain); ?>
                            <?php $swatch = (string) ($form['swatch'] ?? ''); ?>
                            <div class="mb-3">
                                <label class="form-check form-switch">
                                    <input type="checkbox" class="form-check-input" name="has_swatch" value="1" <?= $swatch !== '' ? 'checked' : ''; ?>>
                                    <span class="form-check-label"><?= lang('Catalog.fields.swatch'); ?></span>
                                </label>
                                <div class="d-flex align-items-center gap-2">
                                    <input type="color" class="form-control form-control-color<?= isset($errors['swatch']) ? ' is-invalid' : ''; ?>" id="swatch" name="swatch"<?= field_aria('swatch', true, isset($errors['swatch'])); ?> value="<?= esc($swatch !== '' ? $swatch : '#c4a888', 'attr'); ?>" aria-label="<?= esc(lang('Catalog.fields.swatch'), 'attr'); ?>">
                                    <small class="form-hint m-0" id="swatch-hint"><?= lang('Catalog.admin.swatchHint'); ?></small>
                                </div>
                                <?php if (isset($errors['swatch'])): ?>
                                    <div class="invalid-feedback d-block" id="swatch-error"><?= esc($errors['swatch']); ?></div>
                                <?php endif; ?>
                            </div>
                            <?= view($input, ['name' => 'position', 'label' => lang('Catalog.fields.position'), 'value' => (string) ($form['position'] ?? ''), 'errors' => $errors, 'type' => 'number'], $plain); ?>
                        </div>
                    </div>
                    <?= view('IgniterShop\Catalog\Views\Admin\partials\translations', [
                        'locales' => $locales,
                        'form'    => $form,
                        'errors'  => $errors,
                        'fields'  => ['name' => 'text'],
                        'placeholders' => ['name' => lang('Catalog.placeholders.valueName')],
                    ], $plain); ?>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><?= lang('Catalog.admin.save'); ?></button>
                        <a href="<?= url_to('admin-catalog-option-edit', $option->id); ?>" class="btn btn-link"><?= lang('Catalog.admin.cancel'); ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
