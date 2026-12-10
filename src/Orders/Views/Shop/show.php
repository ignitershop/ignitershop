<?php

/**
 * The customer's order page. The signed-in owner gets it inside the account
 * (the account layout, navigation item "orders"); a guest with a signed link
 * gets the plain shop layout.
 *
 * @var bool $owner
 */
?>
<?= $this->extend($owner ? config('Layouts')->account : config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Orders.shop.title', [$order->number])); ?><?= $this->endSection(); ?>

<?php if ($owner) : ?>
<?= $this->section('content'); ?>
<?= $this->include('IgniterShop\Orders\Views\Shop\_page'); ?>
<?= $this->endSection(); ?>
<?php else : ?>
<?= $this->section('main'); ?>
<main class="mx-auto max-w-4xl px-6 py-12">
    <?= $this->include('IgniterShop\Orders\Views\Shop\_page'); ?>
</main>
<?= $this->endSection(); ?>
<?php endif; ?>
