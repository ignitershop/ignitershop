<?php

/**
 * A new tax class: its name and rate; the code and the first day are
 * advanced fields with a default.
 *
 * @var array<string, string> $errors
 * @var array<string, mixed>  $form
 * @var list<string>          $locales default first
 * @var string                $today   Y-m-d
 */
$advancedOpen  = isset($errors['code']) || isset($errors['valid_from']);
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Tax.admin.new'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-tax-classes'); ?>"><?= lang('Tax.admin.title'); ?></a></div>
                <h2 class="page-title"><?= lang('Tax.admin.new'); ?></h2>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Tax.admin.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-tax-class-create'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row">
                <div class="col-lg-8">
                    <div class="card mb-3">
                        <div class="card-body">
                            <?= view('IgniterShop\Tax\Views\Admin\_names', ['names' => $form['names'], 'errors' => $errors, 'locales' => $locales]); ?>
                            <div class="mb-3">
                                <label class="form-label required" for="field-rate"><?= lang('Tax.fields.rate'); ?></label>
                                <div class="input-group">
                                    <input type="text" inputmode="decimal" class="form-control<?= isset($errors['rate']) ? ' is-invalid' : ''; ?>" id="field-rate" name="rate"<?= field_aria('field-rate', true, isset($errors['rate'])); ?> value="<?= esc((string) $form['rate'], 'attr'); ?>" placeholder="<?= esc(lang('Tax.admin.placeholders.rate'), 'attr'); ?>">
                                    <span class="input-group-text">%</span>
                                </div>
                                <small class="form-hint" id="field-rate-hint"><?= lang('Tax.admin.hints.rate'); ?></small>
                                <?php if (isset($errors['rate'])): ?>
                                    <div class="invalid-feedback d-block" id="field-rate-error"><?= esc($errors['rate']); ?></div>
                                <?php endif; ?>
                            </div>
                            <details class="form-advanced"<?= $advancedOpen ? ' open' : ''; ?>>
                                <summary><?= lang('Tax.admin.advanced'); ?></summary>
                                <div class="form-advanced-body">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label" for="field-code"><?= lang('Tax.fields.code'); ?></label>
                                            <input type="text" class="form-control<?= isset($errors['code']) ? ' is-invalid' : ''; ?>" id="field-code" name="code"<?= field_aria('field-code', true, isset($errors['code'])); ?> value="<?= esc((string) $form['code'], 'attr'); ?>" maxlength="32" placeholder="<?= esc(lang('Tax.admin.placeholders.code'), 'attr'); ?>">
                                            <small class="form-hint" id="field-code-hint"><?= lang('Tax.admin.hints.code'); ?></small>
                                            <?php if (isset($errors['code'])): ?>
                                                <div class="invalid-feedback d-block" id="field-code-error"><?= esc($errors['code']); ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label" for="field-valid-from"><?= lang('Tax.fields.valid_from'); ?></label>
                                            <input type="date" class="form-control<?= isset($errors['valid_from']) ? ' is-invalid' : ''; ?>" id="field-valid-from" name="valid_from"<?= field_aria('field-valid-from', true, isset($errors['valid_from'])); ?> value="<?= esc((string) $form['valid_from'], 'attr'); ?>" max="<?= esc($today, 'attr'); ?>">
                                            <small class="form-hint" id="field-valid-from-hint"><?= lang('Tax.admin.hints.firstDay'); ?></small>
                                            <?php if (isset($errors['valid_from'])): ?>
                                                <div class="invalid-feedback d-block" id="field-valid-from-error"><?= esc($errors['valid_from']); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= lang('Tax.admin.save'); ?></button>
                <a href="<?= url_to('admin-tax-classes'); ?>" class="btn btn-link"><?= lang('Tax.admin.cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
