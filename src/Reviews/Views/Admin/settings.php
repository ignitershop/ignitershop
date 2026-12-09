<?php

/**
 * Marketing › Reviews › Settings.
 *
 * @var array<string, bool|int|string> $form
 * @var array<string, string>          $errors
 */
$switches = ['autoApprove', 'requestsEnabled', 'requireMarketingConsent'];
$numbers  = ['requestDelayDays' => [1, 90], 'requestMaxAgeDays' => [1, 365]];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Reviews.admin.settings'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-reviews'); ?>"><?= lang('Reviews.admin.title'); ?></a></div>
        <h2 class="page-title"><?= lang('Reviews.admin.settings'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Reviews.admin.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-review-settings-update'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="card col-lg-8">
                <div class="card-body">
                    <?php foreach ($switches as $field): ?>
                        <label class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="<?= $field; ?>" value="1"<?= $form[$field] === true ? ' checked' : ''; ?>>
                            <span class="form-check-label"><?= lang('Reviews.admin.fields.' . $field); ?></span>
                            <span class="form-check-description"><?= lang('Reviews.admin.hints.' . $field); ?></span>
                        </label>
                    <?php endforeach; ?>
                    <div class="row mt-2">
                        <?php foreach ($numbers as $field => [$min, $max]): ?>
                            <?php $error = $errors[$field] ?? null; ?>
                            <div class="col-md-6 mb-3">
                                <label class="form-label required" for="reviews-<?= $field; ?>"><?= lang('Reviews.admin.fields.' . $field); ?></label>
                                <div class="input-group">
                                    <input type="number" class="form-control<?= $error === null ? '' : ' is-invalid'; ?>" id="reviews-<?= $field; ?>" name="<?= $field; ?>"<?= field_aria('reviews-' . $field, true, $error !== null); ?>
                                           value="<?= esc((string) $form[$field], 'attr'); ?>" placeholder="<?= esc(lang('Reviews.admin.placeholders.' . $field), 'attr'); ?>" min="<?= $min; ?>" max="<?= $max; ?>" required>
                                    <span class="input-group-text"><?= lang('Reviews.admin.days'); ?></span>
                                </div>
                                <small class="form-hint" id="reviews-<?= $field; ?>-hint"><?= lang('Reviews.admin.hints.' . $field); ?></small>
                                <?php if ($error !== null): ?>
                                    <div class="invalid-feedback d-block" id="reviews-<?= $field; ?>-error"><?= esc($error); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Reviews.admin.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
