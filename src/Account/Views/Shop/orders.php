<?php
/**
 * @var list<IgniterShop\Orders\Entities\Order> $orders
 * @var int                                 $page
 * @var int                                 $pages
 */
?>
<?= $this->extend('IgniterShop\Account\Views\Shop\layout'); ?>

<?= $this->section('title'); ?><?= esc(lang('Account.orders.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="text-4xl sm:text-5xl"><?= esc(lang('Account.orders.title')); ?></h1>

<?php if ($orders === []) : ?>
    <p class="panel mt-6 px-5 py-6 text-ink-muted"><?= esc(lang('Account.orders.empty')); ?></p>
<?php else : ?>
    <div class="mt-6">
        <?= $this->include('IgniterShop\Account\Views\Shop\_orders_table'); ?>
    </div>

    <?php if ($pages > 1) : ?>
        <nav class="mt-6 flex items-center gap-4 text-sm" aria-label="<?= esc(lang('Account.orders.pageOf', [$page, $pages]), 'attr'); ?>">
            <?php if ($page > 1) : ?>
                <a href="<?= esc(url_to('account-orders') . '?page=' . ($page - 1), 'attr'); ?>" rel="prev" class="underline underline-offset-4"><?= esc(lang('Account.orders.previous')); ?></a>
            <?php endif; ?>
            <span class="text-ink-muted"><?= esc(lang('Account.orders.pageOf', [$page, $pages])); ?></span>
            <?php if ($page < $pages) : ?>
                <a href="<?= esc(url_to('account-orders') . '?page=' . ($page + 1), 'attr'); ?>" rel="next" class="underline underline-offset-4"><?= esc(lang('Account.orders.next')); ?></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection(); ?>
