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

<section class="panel mt-8 p-5 sm:p-6">
    <h2 class="eyebrow"><?= esc(lang('Account.privacy.exportTitle')); ?></h2>
    <p class="mt-3 max-w-prose text-sm text-ink-muted"><?= esc(lang('Account.privacy.exportText')); ?></p>
    <a href="<?= esc(url_to('account-export'), 'attr'); ?>" download class="btn btn-secondary btn-sm mt-4">
        <?= esc(lang('Account.privacy.exportButton')); ?>
    </a>
</section>

<section class="panel mt-6 p-5 sm:p-6">
    <h2 class="eyebrow"><?= esc(lang('Account.privacy.deleteTitle')); ?></h2>
    <p class="mt-3 max-w-prose text-sm text-ink-muted"><?= esc(lang('Account.privacy.deleteText')); ?></p>
    <?php if ($isStaff): ?>
        <p class="mt-4 max-w-prose text-sm text-ink-muted"><?= esc(lang('Account.delete.staff')); ?></p>
    <?php else: ?>
        <a href="<?= esc(url_to('account-delete-confirm'), 'attr'); ?>" class="mt-4 inline-block text-sm font-bold text-danger underline underline-offset-4">
            <?= esc(lang('Account.privacy.deleteLink')); ?>
        </a>
    <?php endif; ?>
</section>
<?= $this->endSection(); ?>
