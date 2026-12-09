<?php
/**
 * @var string                                $email
 * @var IgniterShop\Customers\Entities\Customer   $customer
 * @var array<string, string>                 $form
 * @var array<string, string>                 $examples placeholders of the business ids in the billing country
 */
$field = fn (string $name, string $label, string $type = 'text', bool $required = false, string $autocomplete = ''): string => view(
    'IgniterShop\Account\Views\Shop\_input',
    ['name' => $name, 'label' => $label, 'value' => $form[$name] ?? '', 'type' => $type, 'required' => $required, 'autocomplete' => $autocomplete, 'example' => $examples[$name] ?? null],
    ['saveData' => false],
);
$buttonClass = 'rounded-md bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-700';
?>
<?= $this->extend('IgniterShop\Account\Views\Shop\layout'); ?>

<?= $this->section('title'); ?><?= esc(lang('Account.profile.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="text-4xl sm:text-5xl"><?= esc(lang('Account.profile.title')); ?></h1>

<form action="<?= esc(url_to('account-profile-update'), 'attr'); ?>" method="post" class="mt-8 space-y-8" novalidate>
    <?= csrf_field(); ?>
    <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="mb-2 text-lg font-semibold"><?= esc(lang('Account.profile.details')); ?></legend>
        <div class="sm:col-span-2">
            <label for="account-email" class="block text-sm font-medium"><?= esc(lang('Account.profile.email')); ?></label>
            <input type="email" id="account-email" value="<?= esc($email, 'attr'); ?>" readonly aria-describedby="account-email-note"
                class="mt-1 w-full rounded-md border border-stone-200 bg-stone-50 px-3 py-2 text-stone-600">
            <p id="account-email-note" class="mt-1 text-xs text-stone-600"><?= esc(lang('Account.profile.emailNote')); ?></p>
        </div>
        <?= $field('first_name', lang('Customers.fields.first_name'), 'text', true, 'given-name'); ?>
        <?= $field('last_name', lang('Customers.fields.last_name'), 'text', true, 'family-name'); ?>
        <?= $field('phone', lang('Customers.fields.phone'), 'tel', false, 'tel'); ?>
    </fieldset>

    <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="mb-2 text-lg font-semibold"><?= esc(lang('Account.profile.company')); ?></legend>
        <div class="sm:col-span-2"><?= $field('company_name', lang('Customers.fields.company_name'), 'text', false, 'organization'); ?></div>
        <?= $field('company_id', lang('Customers.fields.company_id')); ?>
        <?= $field('tax_id', lang('Customers.fields.tax_id')); ?>
        <?= $field('vat_id', lang('Customers.fields.vat_id')); ?>
    </fieldset>

    <button type="submit" class="<?= $buttonClass; ?>"><?= esc(lang('Account.profile.save')); ?></button>
</form>

<section class="mt-12 border-t border-stone-200 pt-8">
    <h2 class="text-lg font-semibold"><?= esc(lang('Account.consent.title')); ?></h2>
    <p class="mt-1 text-sm text-stone-600" data-consent-state>
        <?= $customer->hasMarketingConsent()
            ? esc(lang('Account.consent.grantedAt', [$customer->marketing_consent_at->toLocalizedString(lang('App.formats.dateTime'))]))
            : esc(lang('Account.consent.notGranted')); ?>
    </p>
    <form action="<?= esc(url_to('account-consent'), 'attr'); ?>" method="post" class="mt-4 space-y-4">
        <?= csrf_field(); ?>
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="marketing_consent" value="1" class="mt-1"<?= $customer->hasMarketingConsent() ? ' checked' : ''; ?>>
            <span><?= esc(lang('Account.consent.label')); ?></span>
        </label>
        <button type="submit" class="<?= $buttonClass; ?>"><?= esc(lang('Account.consent.save')); ?></button>
    </form>
</section>

<section class="mt-12 border-t border-stone-200 pt-8">
    <h2 class="text-lg font-semibold"><?= esc(lang('Account.password.title')); ?></h2>
    <form action="<?= esc(url_to('account-password'), 'attr'); ?>" method="post" class="mt-4 grid max-w-sm gap-4" novalidate>
        <?= csrf_field(); ?>
        <?php // Lets password managers tie the password to the account ?>
        <input type="email" name="username" value="<?= esc($email, 'attr'); ?>" autocomplete="username" hidden readonly>
        <?= view('IgniterShop\Account\Views\Shop\_input', ['name' => 'current_password', 'label' => lang('Account.password.current'), 'value' => '', 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password'], ['saveData' => false]); ?>
        <?= view('IgniterShop\Account\Views\Shop\_input', ['name' => 'password', 'label' => lang('Account.password.new'), 'value' => '', 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password'], ['saveData' => false]); ?>
        <?= view('IgniterShop\Account\Views\Shop\_input', ['name' => 'password_confirm', 'label' => lang('Account.password.confirm'), 'value' => '', 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password'], ['saveData' => false]); ?>
        <div><button type="submit" class="<?= $buttonClass; ?>"><?= esc(lang('Account.password.submit')); ?></button></div>
    </form>
</section>
<?= $this->endSection(); ?>
