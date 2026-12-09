<?php

/**
 * @var \IgniterShop\Orders\Entities\Order           $order
 * @var list<\IgniterShop\Orders\Entities\OrderItem> $items
 * @var string                                   $locale
 */
$cell = 'padding: 4px 8px 4px 0; border-bottom: 1px solid #e7e5e4; font-size: 14px; line-height: 20px;';
?>
<?= $this->extend('IgniterShop\Orders\Views\Email\seller_layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Orders.sellerMail.new-order.heading', [$order->number])); ?></h1>
<p style="margin: 0 0 16px;">
    <?= esc($order->billing_address['name'] ?? ''); ?> &lt;<?= esc($order->email); ?>&gt;<br>
    <?= esc(lang('Orders.fields.total')); ?>: <strong><?= esc(format_money($order->total_gross, $locale)); ?></strong><br>
    <?= esc(lang('Orders.fields.shipping')); ?>: <?= esc($order->shipping_method_name); ?><br>
    <?= esc(lang('Orders.fields.payment_method')); ?>: <?= esc($order->payment_method_name); ?>
</p>
<?= $this->include('IgniterShop\Orders\Views\Email\_pickup_point'); ?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%;">
    <?php foreach ($items as $item) : ?>
        <tr>
            <td style="<?= $cell; ?>"><?= esc($item->quantity . ' × ' . $item->name); ?><?php if ($item->variant_label !== null) : ?> (<?= esc($item->variant_label); ?>)<?php endif; ?><?php if ($item->personalization !== null) : ?><br><?= esc(lang('Orders.fields.personalization')); ?>: <?= nl2br(esc($item->personalization)); ?><?php endif; ?><?php if ($item->is_made_to_measure) : ?> — <?= esc(lang('Orders.fields.made_to_measure')); ?><?php endif; ?></td>
            <td style="<?= $cell; ?>"><?= esc($item->sku); ?></td>
            <td style="<?= $cell; ?> text-align: right; white-space: nowrap;"><?= esc(format_money($item->line_total_gross, $locale)); ?></td>
        </tr>
    <?php endforeach; ?>
</table>
<?php if ($order->note !== null) : ?>
    <p style="margin: 16px 0 0;"><?= esc(lang('Orders.fields.note')); ?>: <?= esc($order->note); ?></p>
<?php endif; ?>
<?= $this->endSection(); ?>
