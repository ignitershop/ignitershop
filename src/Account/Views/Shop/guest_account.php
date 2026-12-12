<?php

use IgniterShop\Account\Services\GuestAccountService;

/**
 * The pages of the guest account flow on the shop layout.
 *
 * @var string      $page       'sent', 'confirm', 'signIn' or 'invalid'
 * @var string|null $notice     a note above the page's own text
 * @var string|null $email      the address the account is for, on 'confirm'
 * @var int         $orders     how many orders of the address come into it, on 'confirm'
 * @var string|null $action     the signed URL the 'confirm' form posts to
 * @var string|null $privacyUrl the privacy page, when the shop has one
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Account.guest.' . $page . 'Title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-xl px-6 py-12" data-guest-account-page="<?= esc($page, 'attr'); ?>">
    <h1 class="text-3xl"><?= esc(lang('Account.guest.' . $page . 'Title')); ?></h1>
    <?php if ($notice !== null) : ?>
        <p role="status" class="mt-4 rounded-md bg-amber-50 px-4 py-3 text-amber-900"><?= esc($notice); ?></p>
    <?php endif; ?>

    <?php if ($page === 'sent') : ?>
        <p class="mt-4"><?= esc(lang('Account.guest.sent', [(int) ceil((int) setting('Auth.magicLinkLifetime') / 60)])); ?></p>
    <?php elseif ($page === 'confirm') : ?>
        <p class="mt-4"><?= esc(lang('Account.guest.confirmNotice', [$email, $orders])); ?></p>
        <?php if ($privacyUrl !== null) : ?>
            <p class="mt-2"><a href="<?= esc($privacyUrl, 'attr'); ?>" class="underline underline-offset-4"><?= esc(lang('Account.guest.privacy')); ?></a></p>
        <?php endif; ?>
        <form method="post" action="<?= esc((string) $action, 'attr'); ?>" class="mt-6">
            <?= csrf_field(); ?>
            <button type="submit" class="btn btn-primary"><?= esc(lang('Account.guest.confirm')); ?></button>
        </form>
    <?php elseif ($page === 'signIn') : ?>
        <p class="mt-4"><?= esc(lang('Account.guest.signInBody')); ?></p>
        <p class="mt-6"><a href="<?= esc(url_to('login'), 'attr'); ?>" class="btn btn-primary"><?= esc(lang('Account.guest.signIn')); ?></a></p>
    <?php else : ?>
        <p class="mt-4"><?= esc(lang('Account.guest.invalidBody')); ?></p>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
