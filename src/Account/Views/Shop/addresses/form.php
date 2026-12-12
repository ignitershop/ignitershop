<?php
/**
 * @var IgniterShop\Customers\Entities\CustomerAddress|null $address null for a new one
 * @var array<string, string>                           $form
 * @var array<string, string>                           $countries code => name
 */
$flashed      = session('errors');
$countryError = is_array($flashed) && isset($flashed['country_code']);
$field = fn (string $name, string $label, bool $required = false, string $autocomplete = '', string $type = 'text'): string => view(
    'IgniterShop\Account\Views\Shop\_input',
    ['name' => $name, 'label' => $label, 'value' => $form[$name] ?? '', 'type' => $type, 'required' => $required, 'autocomplete' => $autocomplete],
    ['saveData' => false],
);
$title  = lang($address === null ? 'Account.addresses.newTitle' : 'Account.addresses.editTitle');
$action = $address === null ? url_to('account-address-create') : url_to('account-address-update', $address->id);
?>
<?= $this->extend(config('Layouts')->account); ?>

<?= $this->section('title'); ?><?= esc($title); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<p class="mb-4 text-sm"><a href="<?= esc(url_to('account-addresses'), 'attr'); ?>" class="underline underline-offset-4" data-back-to-addresses><span aria-hidden="true">←</span> <?= esc(lang('Account.nav.addresses')); ?></a></p>
<h1 class="text-4xl sm:text-5xl"><?= esc($title); ?></h1>

<form
    action="<?= esc($action, 'attr'); ?>"
    method="post"
    class="panel mt-8 grid max-w-2xl gap-x-4 gap-y-5 p-5 sm:grid-cols-2 sm:p-6"
    novalidate
>
    <?= csrf_field(); ?>

    <?php if ($address === null) : ?>
    <fieldset class="sm:col-span-2">
        <legend class="field-label"><?= esc(lang('Customers.fields.type')); ?> *</legend>
        <div class="flex flex-wrap gap-6">
            <?php foreach (IgniterShop\Customers\Entities\CustomerAddress::TYPES as $type) : ?>
            <label class="check-row items-center">
                <input
                    type="radio"
                    class="check"
                    name="type"
                    value="<?= esc($type, 'attr'); ?>"
                    <?= $form['type'] === $type ? ' checked' : ''; ?>
                >
                <?= esc(lang('Customers.addressTypes.' . $type)); ?>
            </label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <?php else : ?>
    <p class="eyebrow sm:col-span-2"><?= esc(lang('Customers.addressTypes.' . $address->type)); ?></p>
    <?php endif; ?>

    <div class="sm:col-span-2"><?= $field('name', lang('Customers.fields.name'), true, 'name'); ?></div>
    <div class="sm:col-span-2"><?= $field('company', lang('Customers.fields.company'), false, 'organization'); ?></div>
    <div class="sm:col-span-2"><?= $field('street', lang('Customers.fields.street'), true, 'street-address'); ?></div>
    <?= $field('zip', lang('Customers.fields.zip'), true, 'postal-code'); ?>
    <?= $field('city', lang('Customers.fields.city'), true, 'address-level2'); ?>
    <div>
        <label
            for="account-country-code"
            class="field-label"
        ><?= esc(lang('Customers.fields.country_code')); ?> *</label>
        <select
            id="account-country-code"
            name="country_code"
            autocomplete="country"
            required<?= $countryError ? ' aria-invalid="true" aria-describedby="account-country-code-error"' : ''; ?>
            class="field-input field-select"
        >
            <?php if ($form['country_code'] === '') : ?>
            <option
                value=""
                selected
            ><?= esc(lang('Account.addresses.chooseCountry')); ?></option>
            <?php endif; ?>
            <?php foreach ($countries as $code => $name) : ?>
            <option
                value="<?= esc($code, 'attr'); ?>"
                <?= $form['country_code'] === (string) $code ? ' selected' : ''; ?>
            ><?= esc($name); ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($countryError) : ?>
            <p id="account-country-code-error" class="field-error"><?= esc((string) $flashed['country_code']); ?></p>
        <?php endif; ?>
    </div>
    <?= $field('phone', lang('Customers.fields.phone'), false, 'tel', 'tel'); ?>

    <label class="check-row text-sm sm:col-span-2">
        <input
            type="checkbox"
            class="check"
            name="is_default"
            value="1"
            <?= $form['is_default'] === '1' ? ' checked' : ''; ?>
        >
        <?= esc(lang('Account.addresses.makeDefault')); ?>
    </label>

    <div class="flex items-center gap-4 sm:col-span-2">
        <button
            type="submit"
            class="btn btn-primary"
        ><?= esc(lang('Account.addresses.save')); ?></button>
        <a
            href="<?= esc(url_to('account-addresses'), 'attr'); ?>"
            class="text-sm underline underline-offset-4"
        ><?= esc(lang('Account.addresses.cancel')); ?></a>
    </div>
</form>
<?= $this->endSection(); ?>
