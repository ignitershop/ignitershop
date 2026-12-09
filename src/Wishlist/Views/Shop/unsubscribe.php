<?php
/**
 * Withdrawing marketing consent from a wishlist offer e-mail. The form
 * posts to the same signed URL.
 *
 * @var bool $done
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Wishlist.unsubscribe.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop max-w-3xl py-12">
    <h1 class="font-display text-3xl font-semibold"><?= esc(lang('Wishlist.unsubscribe.title')); ?></h1>
    <?php if ($done): ?>
        <p role="status" class="mt-4"><?= esc(lang('Wishlist.unsubscribe.done')); ?></p>
    <?php else: ?>
        <p class="mt-4"><?= esc(lang('Wishlist.unsubscribe.confirm')); ?></p>
        <form method="post" action="<?= esc((string) current_url(true), 'attr'); ?>" class="mt-6">
            <?= csrf_field(); ?>
            <button type="submit" class="btn btn-primary"><?= esc(lang('Wishlist.unsubscribe.button')); ?></button>
        </form>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
