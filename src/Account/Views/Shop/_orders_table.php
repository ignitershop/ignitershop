<?php
/**
 * The customer's orders as cards: number and date, the status and the
 * payment status, the total, then the links of the order. The number links
 * to the order and its link covers the card; the other links sit above it.
 *
 * @var list<IgniterShop\Orders\Entities\Order> $orders
 */
?>
<ul class="space-y-3">
    <?php foreach ($orders as $order) : ?>
        <?php $waiting = $order->awaitsPayment(); ?>
        <li class="panel relative grid grid-cols-[1fr_auto] gap-x-6 gap-y-2 px-5 py-4 sm:flex sm:flex-wrap sm:items-center sm:gap-y-3" data-order="<?= esc($order->number, 'attr'); ?>">
            <div class="contents sm:block sm:min-w-0 sm:flex-1">
                <p class="col-start-1 row-start-1 min-w-0 font-bold sm:col-auto sm:row-auto"><a href="<?= esc(url_to('account-order', $order->public_id), 'attr'); ?>" class="underline-offset-4 hover:underline after:absolute after:inset-0"><span class="sr-only"><?= esc(lang('Account.orders.number')); ?> </span><?= esc($order->number); ?></a></p>
                <p class="col-span-2 text-sm text-ink-muted sm:col-auto"><span class="sr-only"><?= esc(lang('Account.orders.placedAt')); ?> </span><?= esc($order->placed_at->toLocalizedString(lang('App.formats.date'))); ?></p>
            </div>
            <p class="col-span-2 flex flex-wrap gap-2 text-xs font-bold sm:col-auto">
                <span class="rounded-full bg-surface-muted px-2.5 py-1"><span class="sr-only"><?= esc(lang('Account.orders.status')); ?>: </span><?= esc($order->status()->label()); ?></span>
                <span class="rounded-full px-2.5 py-1 <?= $waiting ? 'bg-warning-soft text-warning' : 'bg-surface-muted'; ?>"><span class="sr-only"><?= esc(lang('Account.orders.payment')); ?>: </span><?= esc($order->paymentStatus()->label()); ?></span>
            </p>
            <p class="col-start-2 row-start-1 shrink-0 text-right sm:col-auto sm:row-auto sm:min-w-24 font-bold whitespace-nowrap"><span class="sr-only"><?= esc(lang('Account.orders.total')); ?> </span><?= esc(format_money($order->total_gross)); ?></p>
            <p class="relative col-span-2 flex flex-wrap gap-x-4 gap-y-1 border-t-2 border-line pt-3 text-sm sm:col-auto sm:w-auto sm:border-0 sm:pt-0">
                <a href="<?= esc(url_to('account-order', $order->public_id), 'attr'); ?>" class="font-bold underline underline-offset-4"><?= esc(lang('Account.orders.show')); ?></a>
                <?php
                // The returns and reviews links, when installed; a cell with nothing to offer leaves no gap
                $cells = [];
                if (class_exists(\IgniterShop\Returns\Cells\OrderReturns::class)) {
                    $cells[] = view_cell('IgniterShop\Returns\Cells\OrderReturns::account', ['order' => $order]);
                }
                if (class_exists(\IgniterShop\Reviews\Cells\OrderReviews::class)) {
                    $cells[] = view_cell('IgniterShop\Reviews\Cells\OrderReviews::account', ['order' => $order]);
                }
                ?>
                <?php foreach ($cells as $cell) : ?>
                    <?php if (trim($cell) !== '') : ?>
                        <span><?= $cell; ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </p>
        </li>
    <?php endforeach; ?>
</ul>
