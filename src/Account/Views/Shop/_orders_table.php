<?php
/**
 * @var list<IgniterShop\Orders\Entities\Order> $orders
 */
?>
<div class="overflow-x-auto">
    <table class="w-full text-left text-sm">
        <thead class="border-b border-stone-200 text-stone-600">
            <tr>
                <th scope="col" class="py-2 pr-4 font-medium"><?= esc(lang('Account.orders.number')); ?></th>
                <th scope="col" class="py-2 pr-4 font-medium"><?= esc(lang('Account.orders.placedAt')); ?></th>
                <th scope="col" class="py-2 pr-4 font-medium"><?= esc(lang('Account.orders.status')); ?></th>
                <th scope="col" class="py-2 pr-4 font-medium"><?= esc(lang('Account.orders.payment')); ?></th>
                <th scope="col" class="py-2 pr-4 text-right font-medium"><?= esc(lang('Account.orders.total')); ?></th>
                <th scope="col" class="py-2"><span class="sr-only"><?= esc(lang('Account.orders.show')); ?></span></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($orders as $order) : ?>
                <tr class="border-b border-stone-100">
                    <td class="py-2 pr-4 font-mono"><?= esc($order->number); ?></td>
                    <td class="py-2 pr-4"><?= esc($order->placed_at->toLocalizedString(lang('App.formats.date'))); ?></td>
                    <td class="py-2 pr-4"><?= esc($order->status()->label()); ?></td>
                    <td class="py-2 pr-4"><?= esc($order->paymentStatus()->label()); ?></td>
                    <td class="py-2 pr-4 text-right"><?= esc(format_money($order->total_gross)); ?></td>
                    <td class="py-2 text-right">
                        <a href="<?= esc(url_to('account-order', $order->public_id), 'attr'); ?>" class="underline underline-offset-4"><?= esc(lang('Account.orders.show')); ?></a>
                        <?php if (class_exists(\IgniterShop\Returns\Cells\OrderReturns::class)) : ?>
                            <span class="ml-3"><?= view_cell('IgniterShop\Returns\Cells\OrderReturns::account', ['order' => $order]); ?></span>
                        <?php endif; ?>
                        <?php if (class_exists(\IgniterShop\Reviews\Cells\OrderReviews::class)) : ?>
                            <span class="ml-3"><?= view_cell('IgniterShop\Reviews\Cells\OrderReviews::account', ['order' => $order]); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
