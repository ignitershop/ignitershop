<?php

/**
 * The review page of an order: a card per product, with the form or the
 * review already written.
 *
 * @var IgniterShop\Orders\Entities\Order                                                                            $order
 * @var bool                                                                                                     $canReview
 * @var list<array{item: IgniterShop\Orders\Entities\OrderItem, productId: int, review: IgniterShop\Reviews\Entities\Review|null}> $lines
 * @var string                                                                                                   $action    the page's own (signed) URL, the forms post to it
 * @var string                                                                                                   $name      suggested author name
 * @var int $maxPhotos photos a review may have, 0 for none
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Reviews.order.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop max-w-3xl py-12">
    <h1 class="font-display text-4xl sm:text-5xl"><?= esc(lang('Reviews.order.title')); ?></h1>
    <p class="mt-3 text-ink-muted"><?= esc(lang('Reviews.order.intro', [$order->number])); ?></p>

    <?php if (session()->getFlashdata('message') !== null): ?>
        <div role="status" class="alert mt-6"><?= esc((string) session()->getFlashdata('message')); ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error') !== null): ?>
        <div role="alert" class="alert mt-6"><?= esc((string) session()->getFlashdata('error')); ?></div>
    <?php endif; ?>

    <?php if (! $canReview): ?>
        <p class="mt-8"><?= esc(lang('Reviews.order.notYet')); ?></p>
    <?php elseif ($lines === []): ?>
        <p class="mt-8"><?= esc(lang('Reviews.order.nothing')); ?></p>
    <?php else: ?>
        <div class="mt-8 space-y-6">
            <?php foreach ($lines as $line): ?>
                <?= view('IgniterShop\Reviews\Views\Shop\_order_line', [
                    'line'     => $line,
                    'action'   => $action,
                    'name'     => $name,
                    'input'    => [],
                    'errors'   => [],
                    'justSent' => false,
                    'live'      => false,
                    'maxPhotos' => $maxPhotos,
                ], ['saveData' => false]); ?>
            <?php endforeach; ?>
        </div>
        <p class="mt-8 text-sm text-ink-muted"><?= esc(lang('Reviews.order.consent')); ?></p>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
