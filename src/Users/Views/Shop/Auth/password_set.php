<?php

/** @var CodeIgniter\Shield\Entities\User $user */
?>
<?= $this->extend(config('Auth')->views['layout']); ?>

<?= $this->section('title'); ?><?= lang('Users.password.title'); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="mb-2 text-4xl sm:text-5xl tracking-tight"><?= esc(lang('Users.password.title')); ?></h1>
<p class="mb-6 text-sm text-stone-600"><?= esc(lang('Users.password.intro')); ?></p>

<?= $this->include('IgniterShop\Users\Views\Shop\Auth\_messages'); ?>

<form action="<?= esc(url_to('password-set')); ?>" method="post" class="space-y-5">
    <?= csrf_field(); ?>

    <input type="email" name="email" value="<?= esc($user->email ?? '', 'attr'); ?>" autocomplete="username" hidden>

    <div>
        <label for="password-new" class="block text-sm font-medium text-stone-700"><?= esc(lang('Auth.password')); ?></label>
        <input type="password" id="password-new" name="password" autocomplete="new-password" required
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <div>
        <label for="password-confirm" class="block text-sm font-medium text-stone-700"><?= esc(lang('Auth.passwordConfirm')); ?></label>
        <input type="password" id="password-confirm" name="password_confirm" autocomplete="new-password" required
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <button type="submit" class="btn btn-primary w-full">
        <?= esc(lang('Users.password.submit')); ?>
    </button>
</form>
<?= $this->endSection(); ?>
