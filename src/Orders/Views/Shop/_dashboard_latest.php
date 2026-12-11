<?php
/**
 * The latest order on the account dashboard: number, date, total, the steps
 * and the links.
 *
 * @var bool                                                                    $toPay whether the link says "Pay"
 * @var IgniterShop\Orders\Entities\Order                                       $order
 * @var list<array{key: string, label: string, state: 'current'|'done'|'todo'}> $steps
 */
?>
<section class="panel relative px-5 py-4 sm:col-span-2" data-dashboard-order="<?= esc($order->number, 'attr'); ?>">
    <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
        <h2 class="eyebrow"><?= esc(lang('Orders.dashboard.latest')); ?></h2>
        <p class="text-sm text-ink-muted"><?= esc($order->placed_at->toLocalizedString(lang('App.formats.date'))); ?></p>
    </div>
    <p class="mt-2 flex flex-wrap items-baseline justify-between gap-x-6 text-lg font-bold">
        <a href="<?= esc(url_to('account-order', $order->public_id), 'attr'); ?>" class="underline-offset-4 hover:underline after:absolute after:inset-0"><span class="sr-only"><?= esc(lang('Account.orders.number')); ?> </span><?= esc($order->number); ?></a>
        <span><?= esc(format_money($order->total_gross)); ?></span>
    </p>
    <?php if ($steps !== []) : ?>
        <?= view('IgniterShop\Orders\Views\Shop\_progress', ['steps' => $steps], ['saveData' => false]); ?>
    <?php endif; ?>
    <?php if ($order->isCancelled()) : ?>
        <p class="mt-3 text-sm font-bold" data-order-status><span class="rounded-full bg-surface-muted px-2.5 py-1"><span class="sr-only"><?= esc(lang('Account.orders.status')); ?>: </span><?= esc($order->status()->label()); ?></span></p>
    <?php endif; ?>
    <p class="relative mt-4 flex flex-wrap gap-3">
        <a href="<?= esc(url_to('account-order', $order->public_id), 'attr'); ?>" class="btn <?= $toPay ? 'btn-primary' : 'btn-secondary'; ?> btn-sm"><?= esc(lang($toPay ? 'Orders.dashboard.pay' : 'Orders.dashboard.view')); ?></a>
    </p>
</section>
