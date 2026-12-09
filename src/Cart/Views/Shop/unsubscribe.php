<?php
/**
 * Unsubscribing from cart reminders: a confirmation button, then the
 * result.
 *
 * @var string $action the signed URL the button posts to
 * @var bool   $done   whether the address is unsubscribed
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Cart.reminder.unsubscribe.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop max-w-2xl py-12">
    <h1 class="font-display text-4xl sm:text-5xl"><?= esc(lang('Cart.reminder.unsubscribe.title')); ?></h1>

    <?php if ($done) : ?>
        <p role="status" class="alert alert-success mt-6" data-unsubscribed><?= esc(lang('Cart.reminder.unsubscribe.done')); ?></p>
    <?php else : ?>
        <p class="mt-6"><?= esc(lang('Cart.reminder.unsubscribe.text')); ?></p>
        <form action="<?= esc($action, 'attr'); ?>" method="post" class="mt-6">
            <?= csrf_field(); ?>
            <button type="submit" class="btn"><?= esc(lang('Cart.reminder.unsubscribe.button')); ?></button>
        </form>
    <?php endif; ?>

    <p class="mt-8"><a href="<?= esc(site_url('/'), 'attr'); ?>" class="link"><?= esc(lang('Cart.continueShopping')); ?></a></p>
</main>
<?= $this->endSection(); ?>
