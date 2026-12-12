<?php

/**
 * Orders › Settings.
 *
 * @var array<string, string> $form
 * @var array<string, string> $errors
 */
$error     = $errors['unpaidOrderLifetime'] ?? null;
$linkError = $errors['linkLifetimeDays'] ?? null;
$shipError = $errors['shipWithinWorkingDays'] ?? null;
$noteError = $errors['madeToOrderNote'] ?? null;
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Orders.settings.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-orders'); ?>"><?= lang('Orders.admin.title'); ?></a></div>
        <h2 class="page-title"><?= lang('Orders.settings.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Orders.settings.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-order-settings-update'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="card col-lg-8">
                <div class="card-body">
                    <h3 class="card-title"><?= lang('Orders.settings.unpaidTitle'); ?></h3>
                    <div class="mb-3">
                        <label class="form-label" for="orders-unpaidOrderLifetime"><?= lang('Orders.settings.fields.unpaidOrderLifetime'); ?></label>
                        <div class="input-group w-auto">
                            <input type="number" class="form-control<?= $error === null ? '' : ' is-invalid'; ?>" id="orders-unpaidOrderLifetime" name="unpaidOrderLifetime"<?= field_aria('orders-unpaidOrderLifetime', true, $error !== null); ?>
                                   value="<?= esc($form['unpaidOrderLifetime'], 'attr'); ?>" placeholder="<?= esc(lang('Orders.settings.off'), 'attr'); ?>" min="0" max="365">
                            <span class="input-group-text"><?= lang('Orders.settings.days'); ?></span>
                        </div>
                        <small class="form-hint" id="orders-unpaidOrderLifetime-hint"><?= lang('Orders.settings.hints.unpaidOrderLifetime'); ?></small>
                        <?php if ($error !== null): ?>
                            <div class="invalid-feedback d-block" id="orders-unpaidOrderLifetime-error"><?= esc($error); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="card col-lg-8 mt-3">
                <div class="card-body">
                    <h3 class="card-title"><?= lang('Orders.settings.linksTitle'); ?></h3>
                    <div class="mb-3">
                        <label class="form-label" for="orders-linkLifetimeDays"><?= lang('Orders.settings.fields.linkLifetimeDays'); ?></label>
                        <div class="input-group w-auto">
                            <input type="number" class="form-control<?= $linkError === null ? '' : ' is-invalid'; ?>" id="orders-linkLifetimeDays" name="linkLifetimeDays"<?= field_aria('orders-linkLifetimeDays', true, $linkError !== null); ?>
                                   value="<?= esc($form['linkLifetimeDays'], 'attr'); ?>" placeholder="<?= esc(lang('Orders.settings.never'), 'attr'); ?>" min="0" max="3650">
                            <span class="input-group-text"><?= lang('Orders.settings.days'); ?></span>
                        </div>
                        <small class="form-hint" id="orders-linkLifetimeDays-hint"><?= lang('Orders.settings.hints.linkLifetimeDays'); ?></small>
                        <?php if ($linkError !== null): ?>
                            <div class="invalid-feedback d-block" id="orders-linkLifetimeDays-error"><?= esc($linkError); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="card col-lg-8 mt-3">
                <div class="card-body">
                    <h3 class="card-title"><?= lang('Orders.settings.dispatchTitle'); ?></h3>
                    <div class="mb-3">
                        <label class="form-label" for="orders-shipWithinWorkingDays"><?= lang('Orders.settings.fields.shipWithinWorkingDays'); ?></label>
                        <div class="input-group w-auto">
                            <input type="number" class="form-control<?= $shipError === null ? '' : ' is-invalid'; ?>" id="orders-shipWithinWorkingDays" name="shipWithinWorkingDays"<?= field_aria('orders-shipWithinWorkingDays', true, $shipError !== null); ?>
                                   value="<?= esc($form['shipWithinWorkingDays'], 'attr'); ?>" placeholder="<?= esc(lang('Orders.settings.off'), 'attr'); ?>" min="0" max="365">
                            <span class="input-group-text"><?= lang('Orders.settings.workingDays'); ?></span>
                        </div>
                        <small class="form-hint" id="orders-shipWithinWorkingDays-hint"><?= lang('Orders.settings.hints.shipWithinWorkingDays'); ?></small>
                        <?php if ($shipError !== null): ?>
                            <div class="invalid-feedback d-block" id="orders-shipWithinWorkingDays-error"><?= esc($shipError); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="orders-madeToOrderNote"><?= lang('Orders.settings.fields.madeToOrderNote'); ?></label>
                        <textarea class="form-control<?= $noteError === null ? '' : ' is-invalid'; ?>" id="orders-madeToOrderNote" name="madeToOrderNote" rows="3" maxlength="500"<?= field_aria('orders-madeToOrderNote', true, $noteError !== null); ?>><?= esc($form['madeToOrderNote']); ?></textarea>
                        <small class="form-hint" id="orders-madeToOrderNote-hint"><?= lang('Orders.settings.hints.madeToOrderNote'); ?></small>
                        <?php if ($noteError !== null): ?>
                            <div class="invalid-feedback d-block" id="orders-madeToOrderNote-error"><?= esc($noteError); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Orders.settings.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
