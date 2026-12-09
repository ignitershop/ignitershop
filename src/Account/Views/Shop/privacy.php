<?php
/**
 * @var IgniterShop\Customers\Entities\Customer $customer
 * @var bool                                    $isStaff
 */
?>
<?= $this->extend('IgniterShop\Account\Views\Shop\layout'); ?>

<?= $this->section('title'); ?><?= esc(lang('Account.privacy.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="text-4xl sm:text-5xl"><?= esc(lang('Account.privacy.title')); ?></h1>

<section class="mt-8">
    <h2 class="text-lg font-semibold"><?= esc(lang('Account.privacy.exportTitle')); ?></h2>
    <p class="mt-2 max-w-prose text-sm text-stone-700"><?= esc(lang('Account.privacy.exportText')); ?></p>
    <a href="<?= esc(url_to('account-export'), 'attr'); ?>" download class="btn btn-primary btn-sm mt-4">
        <?= esc(lang('Account.privacy.exportButton')); ?>
    </a>
</section>

<section class="mt-12 border-t border-stone-200 pt-8">
    <h2 class="text-lg font-semibold"><?= esc(lang('Account.privacy.deleteTitle')); ?></h2>
    <p class="mt-2 max-w-prose text-sm text-stone-700"><?= esc(lang('Account.privacy.deleteText')); ?></p>
    <?php if ($isStaff): ?>
        <p class="mt-4 max-w-prose text-sm text-stone-700"><?= esc(lang('Account.delete.staff')); ?></p>
    <?php else: ?>
        <a href="<?= esc(url_to('account-delete-confirm'), 'attr'); ?>" class="mt-4 inline-block text-sm text-red-700 underline underline-offset-4">
            <?= esc(lang('Account.privacy.deleteLink')); ?>
        </a>
    <?php endif; ?>
</section>
<?= $this->endSection(); ?>
