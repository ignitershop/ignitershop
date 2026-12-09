<?php

/**
 * A genuine review link past its expiry.
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Reviews.order.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop max-w-3xl py-12">
    <h1 class="font-display text-4xl sm:text-5xl"><?= esc(lang('Reviews.order.title')); ?></h1>
    <p class="mt-4"><?= esc(lang('Reviews.order.expired')); ?></p>
</main>
<?= $this->endSection(); ?>
