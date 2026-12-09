<?php

/**
 * Marketing › Cookies and measuring.
 *
 * @var array<string, string>                                  $form
 * @var array<string, string>                                  $errors
 * @var int                                                    $version
 * @var array{total: int, analytics: int, marketing: int}      $records
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Consent.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Consent.admin.title'); ?></h2>
        <div class="text-secondary mt-1"><?= lang('Consent.admin.intro'); ?></div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Consent.admin.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-consent-update'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row row-cards">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-body">
                            <?php foreach (IgniterShop\Consent\Services\ConsentSettings::FIELDS as $field): ?>
                                <?php $error = $errors[$field] ?? null; ?>
                                <div class="mb-3">
                                    <label class="form-label" for="consent-<?= $field; ?>"><?= lang('Consent.admin.fields.' . $field); ?></label>
                                    <input type="text" class="form-control font-monospace<?= $error === null ? '' : ' is-invalid'; ?>" id="consent-<?= $field; ?>" name="<?= $field; ?>"<?= field_aria('consent-' . $field, true, $error !== null); ?>
                                           value="<?= esc($form[$field] ?? '', 'attr'); ?>" placeholder="<?= esc(lang('Consent.admin.placeholders.' . $field), 'attr'); ?>" autocomplete="off" spellcheck="false">
                                    <small class="form-hint" id="consent-<?= $field; ?>-hint"><?= lang('Consent.admin.hints.' . $field); ?></small>
                                    <?php if ($error !== null): ?>
                                        <div class="invalid-feedback d-block" id="consent-<?= $field; ?>-error"><?= esc($error); ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            <label class="form-check mt-4">
                                <input class="form-check-input" type="checkbox" name="askAgain" value="1">
                                <span class="form-check-label"><?= lang('Consent.admin.askAgain'); ?></span>
                                <span class="form-check-description"><?= esc(lang('Consent.admin.askAgainHint', [$version])); ?></span>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-body text-secondary" data-consent-records>
                            <?= esc(lang('Consent.admin.records', [$records['total'], $records['analytics'], $records['marketing']])); ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Consent.admin.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
