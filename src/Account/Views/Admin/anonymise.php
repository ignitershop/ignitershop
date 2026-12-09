<?php

/**
 * Confirmation step of the GDPR erasure.
 *
 * @var \IgniterShop\Customers\Entities\Customer $customer
 * @var array{reason: string}                $form
 * @var array<string, string>                $errors
 * @var bool                                 $deletesAccount
 * @var bool                                 $keepsAccount
 * @var int                                  $openOrders
 */
$reasonError  = $errors['reason'] ?? null;
$confirmError = $errors['confirm'] ?? null;
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Customers.admin.anonymise.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-customer-show', $customer->id); ?>"><?= esc($customer->email); ?></a></div>
        <h2 class="page-title"><?= lang('Customers.admin.anonymise.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <form method="post" action="<?= url_to('admin-customer-anonymise', $customer->id); ?>" class="card card-md" novalidate>
            <?= csrf_field(); ?>
            <div class="card-status-top bg-danger"></div>
            <div class="card-body">
                <p><?= lang('Customers.admin.anonymise.intro'); ?></p>
                <ul>
                    <li><?= lang('Customers.admin.anonymise.removesDetails'); ?></li>
                    <li><?= lang('Customers.admin.anonymise.keepsOrders'); ?></li>
                    <?php if ($deletesAccount): ?>
                        <li data-deletes-account><?= lang('Customers.admin.anonymise.deletesAccount'); ?></li>
                    <?php elseif ($keepsAccount): ?>
                        <li><?= lang('Customers.admin.anonymise.keepsStaffAccount'); ?></li>
                    <?php endif; ?>
                </ul>
                <?php if ($openOrders > 0): ?>
                    <div class="alert alert-warning" role="alert" data-open-orders><?= esc(lang('Customers.admin.anonymise.openOrders', [$openOrders])); ?></div>
                <?php endif; ?>
                <p class="text-danger fw-bold"><?= lang('Customers.admin.anonymise.irreversible'); ?></p>

                <div class="mb-3">
                    <label class="form-label required" for="field-reason"><?= lang('Customers.admin.anonymise.reason'); ?></label>
                    <textarea id="field-reason" name="reason"<?= field_aria('field-reason', true, $reasonError !== null); ?> rows="3" maxlength="500" placeholder="<?= esc(lang('Customers.placeholders.reason'), 'attr'); ?>" class="form-control<?= $reasonError === null ? '' : ' is-invalid'; ?>"><?= esc($form['reason']); ?></textarea>
                    <small class="form-hint" id="field-reason-hint"><?= lang('Customers.admin.anonymise.reasonHint'); ?></small>
                    <?php if ($reasonError !== null): ?>
                        <div class="invalid-feedback" id="field-reason-error"><?= esc($reasonError); ?></div>
                    <?php endif; ?>
                </div>
                <label class="form-check">
                    <input type="checkbox" class="form-check-input<?= $confirmError === null ? '' : ' is-invalid'; ?>" id="field-confirm" name="confirm" value="1"<?= field_aria('field-confirm', false, $confirmError !== null); ?>>
                    <span class="form-check-label"><?= esc(lang('Customers.admin.anonymise.confirm')); ?></span>
                </label>
                <?php if ($confirmError !== null): ?>
                    <div class="invalid-feedback d-block" id="field-confirm-error"><?= esc($confirmError); ?></div>
                <?php endif; ?>
            </div>
            <div class="card-footer text-end">
                <a href="<?= url_to('admin-customer-show', $customer->id); ?>" class="btn btn-link"><?= lang('Customers.admin.cancel'); ?></a>
                <button type="submit" class="btn btn-danger"><?= lang('Customers.admin.anonymise.submit'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $reasonError !== null || $confirmError !== null); // shown above, so the layout adds no error toast ?>
