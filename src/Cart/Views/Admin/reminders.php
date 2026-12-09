<?php

/**
 * Marketing › Cart reminders.
 *
 * @var array<string, bool|int|string> $form
 * @var array<string, string>          $errors
 */
$number = static fn (string $field, int $min, int $max): array => [
    'id'    => 'reminder-' . $field,
    'value' => (string) $form[$field],
    'min'   => $min,
    'max'   => $max,
    'error' => $errors[$field] ?? null,
];
$numbers = [
    'delayHours'               => $number('delayHours', 1, 168),
    'secondReminderAfterHours' => $number('secondReminderAfterHours', 0, 336),
    'maxAgeHours'              => $number('maxAgeHours', 1, 720),
];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Cart.reminder.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Cart.reminder.admin.title'); ?></h2>
        <div class="text-secondary mt-1"><?= lang('Cart.reminder.admin.intro'); ?></div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Cart.reminder.admin.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-cart-reminders-update'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row row-cards">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-body">
                            <label class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" name="enabled" value="1"<?= $form['enabled'] === true ? ' checked' : ''; ?>>
                                <span class="form-check-label fw-bold"><?= lang('Cart.reminder.admin.fields.enabled'); ?></span>
                                <span class="form-check-description"><?= lang('Cart.reminder.admin.hints.enabled'); ?></span>
                            </label>
                            <label class="form-check form-switch mb-4">
                                <input class="form-check-input" type="checkbox" name="requireMarketingConsent" value="1"<?= $form['requireMarketingConsent'] === true ? ' checked' : ''; ?>>
                                <span class="form-check-label"><?= lang('Cart.reminder.admin.fields.requireMarketingConsent'); ?></span>
                                <span class="form-check-description"><?= lang('Cart.reminder.admin.hints.requireMarketingConsent'); ?></span>
                            </label>
                            <div class="row">
                                <?php foreach ($numbers as $field => $input): ?>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label required" for="<?= esc($input['id'], 'attr'); ?>"><?= lang('Cart.reminder.admin.fields.' . $field); ?></label>
                                        <div class="input-group">
                                            <input type="number" class="form-control<?= $input['error'] === null ? '' : ' is-invalid'; ?>" id="<?= esc($input['id'], 'attr'); ?>" name="<?= esc($field, 'attr'); ?>"<?= field_aria($input['id'], true, $input['error'] !== null); ?>
                                                   value="<?= esc($input['value'], 'attr'); ?>" placeholder="<?= esc(lang('Cart.reminder.admin.placeholders.' . $field), 'attr'); ?>" min="<?= $input['min']; ?>" max="<?= $input['max']; ?>" required>
                                            <span class="input-group-text"><?= lang('Cart.reminder.admin.hours'); ?></span>
                                        </div>
                                        <small class="form-hint" id="<?= esc($input['id'] . '-hint', 'attr'); ?>"><?= lang('Cart.reminder.admin.hints.' . $field); ?></small>
                                        <?php if ($input['error'] !== null): ?>
                                            <div class="invalid-feedback d-block" id="<?= esc($input['id'] . '-error', 'attr'); ?>"><?= esc($input['error']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-body">
                            <h3 class="card-title"><?= lang('Cart.reminder.admin.legalTitle'); ?></h3>
                            <p class="text-secondary mb-0"><?= lang('Cart.reminder.admin.legal'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Cart.reminder.admin.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
