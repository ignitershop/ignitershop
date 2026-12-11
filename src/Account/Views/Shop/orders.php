<?php

use IgniterShop\Account\Libraries\PageWindow;

/**
 * @var list<IgniterShop\Orders\Entities\Order> $orders
 * @var int                                 $page
 * @var int                                 $pages
 */
?>
<?= $this->extend(config('Layouts')->account); ?>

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
        <nav class="mt-6 flex flex-wrap items-center justify-center gap-2 text-sm" aria-label="<?= esc(lang('Account.orders.pageOf', [$page, $pages]), 'attr'); ?>">
            <?php if ($page > 1) : ?>
                <a href="<?= esc(url_to('account-orders') . '?page=' . ($page - 1), 'attr'); ?>" rel="prev" class="btn btn-secondary btn-sm"><?= esc(lang('Account.orders.previous')); ?></a>
            <?php endif; ?>
            <?php foreach (PageWindow::pages($page, $pages) as $number) : ?>
                <?php if ($number === null) : ?>
                    <span class="px-1 text-ink-muted" aria-hidden="true">&hellip;</span>
                <?php elseif ($number === $page) : ?>
                    <span class="btn btn-primary btn-sm" aria-current="page"><span class="sr-only"><?= esc(lang('Account.orders.page')); ?> </span><?= esc((string) $number); ?></span>
                <?php else : ?>
                    <a href="<?= esc(url_to('account-orders') . '?page=' . $number, 'attr'); ?>" class="btn btn-secondary btn-sm"><span class="sr-only"><?= esc(lang('Account.orders.page')); ?> </span><?= esc((string) $number); ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($page < $pages) : ?>
                <a href="<?= esc(url_to('account-orders') . '?page=' . ($page + 1), 'attr'); ?>" rel="next" class="btn btn-secondary btn-sm"><?= esc(lang('Account.orders.next')); ?></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection(); ?>
