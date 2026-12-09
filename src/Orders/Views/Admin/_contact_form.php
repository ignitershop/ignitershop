<?php

/**
 * Edit of the order's contact details and addresses, folded until opened
 * (or when the last attempt had errors). Only for orders not shipped yet.
 *
 * @var \IgniterShop\Orders\Entities\Order $order
 * @var array<string, string>          $contact       field => value
 * @var array<string, string>          $contactErrors field => error
 * @var array<string, string>          $contactExamples placeholders of the business ids in the billing country
 */
$field = static function (string $name, string $label, array $contact, array $errors, string $type = 'text', bool $required = false) use ($contactExamples): string {
    $id      = 'contact-' . str_replace('_', '-', $name);
    $error   = $errors[$name] ?? null;
    $key     = 'Orders.placeholders.' . preg_replace('/^(billing|shipping)_/', '', $name);
    $example = $contactExamples[$name] ?? lang($key);
    $example = $example === $key ? '' : $example;

    return '<div class="mb-2">'
        . '<label class="form-label' . ($required ? ' required' : '') . '" for="' . esc($id, 'attr') . '">' . esc($label) . '</label>'
        . '<input type="' . esc($type, 'attr') . '" id="' . esc($id, 'attr') . '" name="' . esc($name, 'attr') . '"' . field_aria($id, false, $error !== null) . ' value="' . esc($contact[$name] ?? '', 'attr') . '"'
        . ' placeholder="' . esc($example, 'attr') . '"'
        . ' class="form-control' . ($error === null ? '' : ' is-invalid') . '"' . ($required ? ' required' : '') . '>'
        . ($error === null ? '' : '<div class="invalid-feedback" id="' . esc($id . '-error', 'attr') . '">' . esc($error) . '</div>')
        . '</div>';
};
?>
<details class="form-advanced mb-0" data-contact-form<?= $contactErrors !== [] ? ' open' : ''; ?>>
    <summary><?= icon('edit'); ?> <?= lang('Orders.contact.edit'); ?></summary>
    <form method="post" action="<?= url_to('admin-order-contact', $order->id); ?>" class="form-advanced-body pb-3">
        <?= csrf_field(); ?>
        <p class="form-hint"><?= lang('Orders.contact.hint'); ?></p>
        <?= $field('email', lang('Orders.fields.email'), $contact, $contactErrors, 'email', true); ?>
        <?= $field('phone', lang('Orders.fields.phone'), $contact, $contactErrors, 'tel', true); ?>

        <h4 class="mt-3"><?= lang('Orders.fields.billing_address'); ?></h4>
        <?= $field('billing_name', lang('Orders.fields.name'), $contact, $contactErrors, 'text', true); ?>
        <?= $field('billing_company', lang('Orders.fields.company'), $contact, $contactErrors); ?>
        <?= $field('billing_street', lang('Orders.fields.street'), $contact, $contactErrors, 'text', true); ?>
        <div class="row g-2">
            <div class="col-5"><?= $field('billing_zip', lang('Orders.fields.zip'), $contact, $contactErrors, 'text', true); ?></div>
            <div class="col-7"><?= $field('billing_city', lang('Orders.fields.city'), $contact, $contactErrors, 'text', true); ?></div>
        </div>
        <?= $field('billing_country_code', lang('Orders.fields.country_code'), $contact, $contactErrors, 'text', true); ?>
        <?= $field('company_id', lang('Orders.fields.company_id'), $contact, $contactErrors); ?>
        <?= $field('tax_id', lang('Orders.fields.tax_id'), $contact, $contactErrors); ?>
        <?= $field('vat_id', lang('Orders.fields.vat_id'), $contact, $contactErrors); ?>

        <?php if ($order->shipping_address !== null): ?>
            <h4 class="mt-3"><?= lang('Orders.fields.shipping_address'); ?></h4>
            <?= $field('shipping_name', lang('Orders.fields.name'), $contact, $contactErrors, 'text', true); ?>
            <?= $field('shipping_company', lang('Orders.fields.company'), $contact, $contactErrors); ?>
            <?= $field('shipping_street', lang('Orders.fields.street'), $contact, $contactErrors, 'text', true); ?>
            <div class="row g-2">
                <div class="col-5"><?= $field('shipping_zip', lang('Orders.fields.zip'), $contact, $contactErrors, 'text', true); ?></div>
                <div class="col-7"><?= $field('shipping_city', lang('Orders.fields.city'), $contact, $contactErrors, 'text', true); ?></div>
            </div>
            <?= $field('shipping_country_code', lang('Orders.fields.country_code'), $contact, $contactErrors, 'text', true); ?>
            <?= $field('shipping_phone', lang('Orders.fields.phone'), $contact, $contactErrors, 'tel'); ?>
        <?php endif; ?>

        <button type="submit" class="btn mt-2"><?= lang('Orders.admin.save'); ?></button>
    </form>
</details>
