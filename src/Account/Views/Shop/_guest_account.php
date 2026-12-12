<?php

use IgniterShop\Account\Services\GuestAccountService;

/**
 * The guest account card on the order page.
 *
 * @var string      $state      GuestAccountService::OFFER or SIGN_IN
 * @var string|null $requestUrl signed action of the "Create an account" form, for OFFER
 */
?>
<section class="mt-8 rounded-md border border-stone-200 px-5 py-4 text-sm" data-guest-account="<?= esc($state, 'attr'); ?>">
    <?php if ($state === GuestAccountService::OFFER) : ?>
        <h2 class="font-semibold"><?= esc(lang('Account.guest.offerTitle')); ?></h2>
        <p class="mt-2"><?= esc(lang('Account.guest.offerBody')); ?></p>
        <form method="post" action="<?= esc((string) $requestUrl, 'attr'); ?>" class="mt-4">
            <?= csrf_field(); ?>
            <button type="submit" class="btn btn-secondary"><?= esc(lang('Account.guest.create')); ?></button>
        </form>
    <?php else : ?>
        <h2 class="font-semibold"><?= esc(lang('Account.guest.signInTitle')); ?></h2>
        <p class="mt-2"><?= esc(lang('Account.guest.signInBody')); ?></p>
        <p class="mt-4"><a href="<?= esc(url_to('login'), 'attr'); ?>" class="btn btn-secondary"><?= esc(lang('Account.guest.signIn')); ?></a></p>
    <?php endif; ?>
</section>
