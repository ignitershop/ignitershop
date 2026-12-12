<?php

/**
 * Lines, totals and VAT breakdown of an order. Shared by the customer's
 * order page. An order placed by a seller who is not a VAT payer shows no
 * VAT, only the note saying so.
 *
 * @var \IgniterShop\Orders\Entities\Order           $order
 * @var list<\IgniterShop\Orders\Entities\OrderItem> $items
 * @var array<int, string>                            $itemImages image URL by order item id
 */
?>
<table class="mt-4 w-full text-left text-sm">
    <thead class="border-b border-stone-200 text-stone-600">
        <tr>
            <th scope="col" class="py-2"><?= esc(lang('Orders.fields.product')); ?></th>
            <th scope="col" class="py-2 text-right max-sm:hidden"><?= esc(lang('Orders.fields.unit_price')); ?></th>
            <th scope="col" class="py-2 text-right max-sm:hidden"><?= esc(lang('Orders.fields.quantity')); ?></th>
            <th scope="col" class="py-2 pl-3 text-right"><?= esc(lang('Orders.fields.line_total')); ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($items as $item) : ?>
            <tr class="border-b border-stone-100 align-middle">
                <td class="py-3">
                    <div class="flex items-center gap-3">
                        <?php if (isset($itemImages[$item->id])) : ?>
                            <img src="<?= esc($itemImages[$item->id], 'attr'); ?>" alt="" width="64" height="64" loading="lazy" class="size-16 shrink-0 rounded-control object-cover" data-item-image>
                        <?php endif; ?>
                        <div class="min-w-0">
                            <span class="font-medium"><?= esc($item->name); ?></span>
                            <?php if ($item->variant_label !== null) : ?>
                                <span class="block text-xs text-ink-muted" data-variant><?= esc($item->variant_label); ?></span>
                            <?php endif; ?>
                            <?php if ($item->personalization !== null) : ?>
                                <span class="block text-xs text-ink-muted" data-personalization><?= esc(lang('Orders.fields.personalization')); ?>: <?= nl2br(esc($item->personalization)); ?></span>
                            <?php endif; ?>
                            <?php // On phones the price and quantity move under the name; the columns return from sm up ?>
                            <span class="mt-1 block text-stone-600 sm:hidden" data-item-quantity-price><?= esc((string) $item->quantity); ?> × <?= esc(format_money($item->unit_price_gross)); ?></span>
                        </div>
                    </div>
                </td>
                <td class="py-3 text-right max-sm:hidden"><?= esc(format_money($item->unit_price_gross)); ?></td>
                <td class="py-3 text-right max-sm:hidden"><?= esc((string) $item->quantity); ?></td>
                <td class="py-3 pl-3 text-right whitespace-nowrap"><?= esc(format_money($item->line_total_gross)); ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<dl class="mt-6 ml-auto max-w-sm space-y-2 text-sm">
    <div class="flex justify-between">
        <dt><?= esc(lang('Orders.fields.subtotal')); ?></dt>
        <dd><?= esc(format_money($order->subtotal_gross)); ?></dd>
    </div>
    <div class="flex justify-between">
        <dt><?= esc(lang('Orders.fields.shipping')); ?> (<?= esc($order->shipping_method_name); ?>)</dt>
        <dd><?= esc($order->shipping_gross > 0 ? format_money($order->shipping_gross) : lang('Orders.fields.free')); ?></dd>
    </div>
    <?php if ($order->payment_fee_gross > 0) : ?>
        <div class="flex justify-between">
            <dt><?= esc(lang('Orders.fields.payment_fee')); ?></dt>
            <dd><?= esc(format_money($order->payment_fee_gross)); ?></dd>
        </div>
    <?php endif; ?>
    <?php if ($order->discount_gross > 0) : ?>
        <div class="flex justify-between">
            <dt><?= esc(lang('Orders.fields.discount')); ?></dt>
            <dd>−<?= esc(format_money($order->discount_gross)); ?></dd>
        </div>
    <?php endif; ?>
    <div class="flex justify-between border-t border-stone-200 pt-2 text-base font-semibold">
        <dt><?= esc(lang('Orders.fields.total')); ?></dt>
        <dd><?= esc(format_money($order->total_gross)); ?></dd>
    </div>
    <?php if ($order->sellerIsVatPayer()) : ?>
        <div class="flex justify-between text-stone-600" data-order-vat>
            <dt><?= esc(lang('Orders.fields.vat_included')); ?></dt>
            <dd><?= esc(format_money($order->total_vat)); ?></dd>
        </div>
    <?php endif; ?>
</dl>

<?php if (! $order->sellerIsVatPayer()) : ?>
    <p class="mt-2 ml-auto max-w-sm text-sm text-stone-600" data-not-vat-payer><?= esc(lang('Orders.notVatPayer')); ?></p>
<?php else : ?>
    <table class="mt-6 ml-auto w-full max-w-sm text-right text-sm text-ink-muted" data-vat-breakdown>
        <caption class="pb-1 text-left font-medium"><?= esc(lang('Orders.fields.vat_breakdown')); ?></caption>
        <thead>
            <tr>
                <th scope="col" class="text-left"><?= esc(lang('Orders.fields.vat_rate')); ?></th>
                <th scope="col"><?= esc(lang('Orders.fields.net')); ?></th>
                <th scope="col"><?= esc(lang('Orders.fields.vat')); ?></th>
                <th scope="col"><?= esc(lang('Orders.fields.gross')); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($order->vat_breakdown as $row) : ?>
                <tr>
                    <th scope="row" class="py-0.5 text-left font-normal"><?= esc(format_percent((string) $row['rate'])); ?></th>
                    <td><?= esc(format_money((int) $row['net'])); ?></td>
                    <td><?= esc(format_money((int) $row['vat'])); ?></td>
                    <td><?= esc(format_money((int) $row['gross'])); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
