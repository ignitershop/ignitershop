<?= $this->extend(config('Auth')->views['layout']); ?>

<?= $this->section('title'); ?><?= lang('Auth.useMagicLink'); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="mb-6 text-4xl sm:text-5xl tracking-tight"><?= esc(lang('Auth.checkYourEmail')); ?></h1>

<?php // The lifetime is rounded up to whole minutes, the plural needs a whole number. ?>
<p class="text-sm text-stone-600" role="status">
    <?= esc(lang('Users.magicLinkSent', [(int) ceil(setting('Auth.magicLinkLifetime') / 60)])); ?>
</p>

<p class="mt-6 text-center text-sm">
    <a href="<?= esc(url_to('login')); ?>" class="font-medium text-stone-900 underline underline-offset-2 hover:text-stone-600"><?= esc(lang('Auth.backToLogin')); ?></a>
</p>
<?= $this->endSection(); ?>
