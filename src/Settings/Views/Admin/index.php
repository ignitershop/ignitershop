<?php

/**
 * @var array<string, string|null>  $form
 * @var array<string, string>       $errors
 * @var list<string>                $required
 * @var array<string, list<string>> $groups   card => fields
 * @var array<string, string>       $examples placeholders of the business ids in the seller's country
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Settings.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><?= lang('Admin.menu.settings'); ?></div>
        <h2 class="page-title"><?= lang('Settings.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Settings.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-settings-update'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row row-cards">
                <?php foreach ($groups as $group => $fields): ?>
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title"><?= lang('Settings.groups.' . $group); ?></h3>
                            </div>
                            <div class="card-body">
                                <?php foreach ($fields as $field): ?>
                                    <?php
                                    $id          = 'field-' . $field;
                                    $value       = (string) ($form[$field] ?? '');
                                    $error       = $errors[$field] ?? null;
                                    $hint        = lang('Settings.hints.' . $field);
                                    $hint        = $hint === 'Settings.hints.' . $field ? null : $hint;
                                    $example     = $examples[$field] ?? lang('Settings.placeholders.' . $field);
                                    $placeholder = $example === '' || $example === 'Settings.placeholders.' . $field ? '' : ' placeholder="' . esc($example, 'attr') . '"';
                                    ?>
                                    <div class="mb-3">
                                        <label class="form-label<?= in_array($field, $required, true) ? ' required' : ''; ?>" for="<?= esc($id, 'attr'); ?>"><?= lang('Settings.fields.' . $field); ?></label>
                                        <?php if ($field === 'invoiceFooter'): ?>
                                            <textarea class="form-control<?= $error === null ? '' : ' is-invalid'; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($field, 'attr'); ?>" rows="3"<?= $placeholder . field_aria($id, $hint !== null, $error !== null); ?>><?= esc($value); ?></textarea>
                                        <?php else: ?>
                                            <input type="<?= $field === 'email' ? 'email' : 'text'; ?>" class="form-control<?= $error === null ? '' : ' is-invalid'; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($field, 'attr'); ?>" value="<?= esc($value, 'attr'); ?>"<?= $placeholder . field_aria($id, $hint !== null, $error !== null); ?>>
                                        <?php endif; ?>
                                        <?php if ($hint !== null): ?>
                                            <small class="form-hint" id="<?= esc($id . '-hint', 'attr'); ?>"><?= esc($hint); ?></small>
                                        <?php endif; ?>
                                        <?php if ($error !== null): ?>
                                            <div class="invalid-feedback d-block" id="<?= esc($id . '-error', 'attr'); ?>"><?= esc($error); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Settings.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
