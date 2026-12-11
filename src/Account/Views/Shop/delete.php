<?php
/**
 * @var string $email
 */
?>
<?= $this->extend(config('Layouts')->account); ?>

<?= $this->section('title'); ?><?= esc(lang('Account.delete.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<p class="mb-4 text-sm"><a href="<?= esc(url_to('account-privacy'), 'attr'); ?>" class="underline underline-offset-4" data-back-to-privacy><span aria-hidden="true">←</span> <?= esc(lang('Account.nav.privacy')); ?></a></p>
<h1 class="text-4xl sm:text-5xl"><?= esc(lang('Account.delete.title')); ?></h1>

<div class="mt-6 max-w-prose space-y-2 rounded-card border-2 border-danger bg-danger-soft px-5 py-4 text-sm text-danger">
    <p><?= esc(lang('Account.delete.warning', [$email])); ?></p>
    <p><?= esc(lang('Account.delete.keeps')); ?></p>
</div>

<form action="<?= esc(url_to('account-delete'), 'attr'); ?>" method="post" class="mt-6 grid max-w-sm gap-5" novalidate>
    <?= csrf_field(); ?>
    <?php // Lets password managers tie the password to the account ?>
    <input type="email" name="username" value="<?= esc($email, 'attr'); ?>" autocomplete="username" hidden readonly>
    <?= view('IgniterShop\Account\Views\Shop\_input', ['name' => 'password', 'label' => lang('Auth.password'), 'value' => '', 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password'], ['saveData' => false]); ?>
    <label class="check-row text-sm">
        <input type="checkbox" name="confirm" value="1" class="check" required>
        <span><?= esc(lang('Account.delete.confirm')); ?></span>
    </label>
    <div class="flex flex-wrap items-center gap-4">
        <button type="submit" class="btn btn-danger"><?= esc(lang('Account.delete.submit')); ?></button>
        <a href="<?= esc(url_to('account-privacy'), 'attr'); ?>" class="text-sm underline underline-offset-4"><?= esc(lang('Account.delete.cancel')); ?></a>
    </div>
</form>
<?= $this->endSection(); ?>
