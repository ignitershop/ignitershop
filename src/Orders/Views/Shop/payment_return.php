<?php

/**
 * Back from the gateway in a browser that cannot be shown the order (no
 * session of the payment, not the signed-in owner). Says nothing about
 * the order itself.
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Orders.online.returnTitle')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-2xl px-6 py-12" data-payment-return>
    <h1 class="text-4xl sm:text-5xl"><?= esc(lang('Orders.online.returnTitle')); ?></h1>
    <p class="mt-4"><?= esc(lang('Orders.online.returnBody')); ?></p>
</main>
<?= $this->endSection(); ?>
