<?php

/** @var CodeIgniter\Shield\Entities\User $user */
?>
<?= $this->extend(config('Auth')->views['layout']); ?>

<?= $this->section('title'); ?><?= lang('Auth.email2FATitle'); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="mb-2 text-4xl sm:text-5xl tracking-tight"><?= esc(lang('Auth.email2FATitle')); ?></h1>
<p class="mb-6 text-sm text-stone-600"><?= esc(lang('Auth.confirmEmailAddress')); ?></p>

<?= $this->include('IgniterShop\Users\Views\Shop\Auth\_messages'); ?>

<form action="<?= esc(url_to('auth-action-handle')); ?>" method="post" class="space-y-5">
    <?= csrf_field(); ?>

    <div>
        <label for="email-2fa-email" class="block text-sm font-medium text-stone-700"><?= esc(lang('Users.emailLabel')); ?></label>
        <input type="email" id="email-2fa-email" name="email" inputmode="email" autocomplete="email" required
            value="<?= esc(old('email', $user->email) ?? ''); ?>" placeholder="<?= esc(lang('Users.placeholders.email'), 'attr'); ?>"
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <button type="submit" class="btn btn-primary w-full">
        <?= esc(lang('Auth.send')); ?>
    </button>
</form>
<?= $this->endSection(); ?>
