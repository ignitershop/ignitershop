<?php

/**
 * Withdrawing marketing consent from a review request e-mail. The form
 * posts to the same signed URL.
 *
 * @var bool $done
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Reviews.request.unsubscribeTitle')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop max-w-3xl py-12">
    <h1 class="font-display text-4xl sm:text-5xl"><?= esc(lang('Reviews.request.unsubscribeTitle')); ?></h1>
    <?php if ($done): ?>
        <p role="status" class="mt-4"><?= esc(lang('Reviews.request.unsubscribed')); ?></p>
    <?php else: ?>
        <p class="mt-4"><?= esc(lang('Reviews.request.unsubscribeConfirm')); ?></p>
        <form method="post" action="<?= esc((string) current_url(true), 'attr'); ?>" class="mt-6">
            <?= csrf_field(); ?>
            <button type="submit" class="btn btn-primary"><?= esc(lang('Reviews.request.unsubscribeButton')); ?></button>
        </form>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
