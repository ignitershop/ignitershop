<?php
/**
 * @var string                                  $greetName the customer's first name, '' when the account has none
 * @var list<IgniterShop\Orders\Entities\Order> $orders
 * @var int                                     $ordersTotal
 */
?>
<?= $this->extend('IgniterShop\Account\Views\Shop\layout'); ?>

<?= $this->section('title'); ?><?= esc(lang('Account.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="text-4xl sm:text-5xl"><?= esc($greetName !== '' ? lang('Account.dashboard.greeting', [$greetName]) : lang('Account.title')); ?></h1>

<section class="mt-10">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="eyebrow"><?= esc(lang('Account.dashboard.recentOrders')); ?></h2>
        <?php if ($orders !== []) : ?>
            <a href="<?= esc(url_to('account-orders'), 'attr'); ?>" class="text-sm underline underline-offset-4"><?= esc(lang('Account.dashboard.allOrders', [$ordersTotal])); ?></a>
        <?php endif; ?>
    </div>
    <?php if ($orders === []) : ?>
        <div class="panel mt-4 px-5 py-6 text-ink-muted">
            <p><?= esc(lang('Account.dashboard.noOrders')); ?></p>
            <a href="<?= esc(site_url(), 'attr'); ?>" class="btn btn-primary btn-sm mt-4"><?= esc(lang('Account.dashboard.shop')); ?></a>
        </div>
    <?php else : ?>
        <div class="mt-4">
            <?= $this->include('IgniterShop\Account\Views\Shop\_orders_table'); ?>
        </div>
    <?php endif; ?>
</section>
<?= $this->endSection(); ?>
