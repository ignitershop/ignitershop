<?php

/**
 * @var \IgniterShop\Customers\Entities\Customer $customer
 * @var array<string, string>                $form
 * @var array<string, string>                $errors
 * @var bool                                 $linked
 * @var array<string, string>                $examples placeholders of the business ids in the customer's billing country
 */
$fields = [
    'email'        => ['type' => 'email', 'required' => true],
    'first_name'   => ['type' => 'text', 'required' => false],
    'last_name'    => ['type' => 'text', 'required' => false],
    'phone'        => ['type' => 'tel', 'required' => false],
    'company_name' => ['type' => 'text', 'required' => false],
    'company_id'   => ['type' => 'text', 'required' => false],
    'tax_id'       => ['type' => 'text', 'required' => false],
    'vat_id'       => ['type' => 'text', 'required' => false],
];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Customers.admin.editTitle'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-customer-show', $customer->id); ?>"><?= esc($customer->email); ?></a></div>
        <h2 class="page-title"><?= lang('Customers.admin.editTitle'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <form method="post" action="<?= url_to('admin-customer-update', $customer->id); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="card mb-3">
                <div class="card-body">
                    <?php if ($errors !== []): ?>
                        <div class="alert alert-danger" role="alert">
                            <h4 class="alert-title"><?= lang('Customers.admin.formHasErrors'); ?></h4>
                            <ul class="mb-0">
                                <?php foreach ($errors as $message): ?>
                                    <li><?= esc($message); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <div class="row">
                        <?php foreach ($fields as $field => $options): ?>
                            <?php $error = $errors[$field] ?? null; ?>
                            <?php $example = $examples[$field] ?? lang('Customers.placeholders.' . $field); ?>
                            <?php $hasHint = $field === 'email' && $linked; ?>
                            <div class="col-md-6 mb-3">
                                <label class="form-label<?= $options['required'] ? ' required' : ''; ?>" for="field-<?= esc($field, 'attr'); ?>"><?= lang('Customers.fields.' . $field); ?></label>
                                <input type="<?= esc($options['type'], 'attr'); ?>" id="field-<?= esc($field, 'attr'); ?>" name="<?= esc($field, 'attr'); ?>"<?= field_aria('field-' . $field, $hasHint, $error !== null); ?>
                                       value="<?= esc($form[$field] ?? '', 'attr'); ?>" placeholder="<?= esc($example, 'attr'); ?>" class="form-control<?= $error === null ? '' : ' is-invalid'; ?>">
                                <?php if ($hasHint): ?>
                                    <small class="form-hint" id="field-<?= esc($field, 'attr'); ?>-hint"><?= lang('Customers.admin.emailHint'); ?></small>
                                <?php endif; ?>
                                <?php if ($error !== null): ?>
                                    <div class="invalid-feedback" id="field-<?= esc($field, 'attr'); ?>-error"><?= esc($error); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= lang('Customers.admin.save'); ?></button>
                <a href="<?= url_to('admin-customer-show', $customer->id); ?>" class="btn btn-link"><?= lang('Customers.admin.cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
