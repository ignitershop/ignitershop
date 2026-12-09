<?php
/**
 * @var string                              $greetName
 * @var list<IgniterShop\Orders\Entities\Order> $orders
 * @var int                                 $ordersTotal
 */
?>
<?= $this->extend('IgniterShop\Account\Views\Shop\layout'); ?>

<?= $this->section('title'); ?><?= esc(lang('Account.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="text-4xl sm:text-5xl"><?= esc(lang('Account.dashboard.greeting', [$greetName])); ?></h1>

<section class="mt-8">
    <h2 class="text-lg font-semibold"><?= esc(lang('Account.dashboard.recentOrders')); ?></h2>
    <?php if ($orders === []) : ?>
        <p class="mt-2 text-sm text-stone-600"><?= esc(lang('Account.dashboard.noOrders')); ?></p>
    <?php else : ?>
        <div class="mt-3">
            <?= $this->include('IgniterShop\Account\Views\Shop\_orders_table'); ?>
        </div>
        <p class="mt-3 text-sm">
            <a href="<?= esc(url_to('account-orders'), 'attr'); ?>" class="underline underline-offset-4"><?= esc(lang('Account.dashboard.allOrders', [$ordersTotal])); ?></a>
        </p>
    <?php endif; ?>
</section>

<ul class="mt-10 grid gap-3 text-sm sm:grid-cols-2">
    <?php foreach (['profile' => 'account-profile', 'addresses' => 'account-addresses', 'orders' => 'account-orders', 'privacy' => 'account-privacy'] as $key => $route) : ?>
        <li>
            <a href="<?= esc(url_to($route), 'attr'); ?>" class="block rounded-md border border-stone-200 px-4 py-3 hover:border-stone-400"><?= esc(lang('Account.nav.' . $key)); ?></a>
        </li>
    <?php endforeach; ?>
</ul>
<?= $this->endSection(); ?>
