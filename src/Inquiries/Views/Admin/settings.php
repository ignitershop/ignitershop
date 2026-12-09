<?php

/**
 * Requests › Settings.
 *
 * @var array<string, string> $form
 * @var array<string, string> $errors
 */
$groups = [
    'budget' => ['unit' => 'requests', 'min' => 0, 'fields' => ['anonymousPerHour' => 10000, 'anonymousPerDay' => 100000, 'perEmailPerDay' => 1000]],
    'photos' => ['unit' => 'days', 'min' => 1, 'fields' => ['closedPhotoDays' => 3650, 'photoRetentionDays' => 3650]],
];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Inquiries.settings.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-inquiries'); ?>"><?= lang('Inquiries.admin.title'); ?></a></div>
        <h2 class="page-title"><?= lang('Inquiries.settings.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Inquiries.settings.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-inquiry-settings-update'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row row-cards col-lg-8">
                <?php foreach ($groups as $group => $settings): ?>
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <h3 class="card-title"><?= lang('Inquiries.settings.groups.' . $group); ?></h3>
                                <p class="text-secondary"><?= lang('Inquiries.settings.intro.' . $group); ?></p>
                                <?php foreach ($settings['fields'] as $field => $max): ?>
                                    <?php $error = $errors[$field] ?? null; ?>
                                    <div class="mb-3">
                                        <label class="form-label" for="inquiries-<?= $field; ?>"><?= lang('Inquiries.settings.fields.' . $field); ?></label>
                                        <div class="input-group w-auto">
                                            <input type="number" class="form-control<?= $error === null ? '' : ' is-invalid'; ?>" id="inquiries-<?= $field; ?>" name="<?= $field; ?>"<?= field_aria('inquiries-' . $field, true, $error !== null); ?>
                                                   value="<?= esc($form[$field], 'attr'); ?>" placeholder="<?= esc(lang('Inquiries.settings.off'), 'attr'); ?>" min="<?= $settings['min']; ?>" max="<?= $max; ?>">
                                            <span class="input-group-text"><?= lang('Inquiries.settings.' . $settings['unit']); ?></span>
                                        </div>
                                        <small class="form-hint" id="inquiries-<?= $field; ?>-hint"><?= lang('Inquiries.settings.hints.' . $field); ?></small>
                                        <?php if ($error !== null): ?>
                                            <div class="invalid-feedback d-block" id="inquiries-<?= $field; ?>-error"><?= esc($error); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Inquiries.settings.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
