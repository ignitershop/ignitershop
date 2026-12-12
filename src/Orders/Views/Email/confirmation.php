<?php

/**
 * @var \IgniterShop\Orders\Entities\Order                                                  $order
 * @var list<\IgniterShop\Orders\Entities\OrderItem>                                        $items
 * @var array{message: string, rows: list<array{key: string, label: string, value: string, copy: string|null}>, qr: \IgniterShop\Payments\Data\PaymentQr|null}|null $instructions
 * @var string|null                                                                     $qrImageSrc
 * @var array<int, string>                                                               $itemImages image URL by item id, empty unless Orders::$mailItemImages is on
 * @var string                                                                          $locale
 */
$mailFont = config('Mail')->emailTheme()['font'];
$cell  = 'padding: 6px 0; border-bottom: 1px solid #e7e5e4; font-family: ' . $mailFont . '; font-size: 14px; line-height: 20px; color: #1c1917;';
$right = $cell . ' text-align: right; white-space: nowrap;';
$text  = 'font-family: Helvetica, Arial, sans-serif; font-size: 14px; line-height: 20px; color: #1c1917;';
$imageWidth = config(IgniterShop\Orders\Config\Orders::class)->mailItemImageWidth;
$money = static fn (int $cents): string => format_money($cents, $locale);
?>
<?= $this->extend('IgniterShop\Orders\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Orders.mail.confirmation.heading', [$order->number])); ?></h1>
<p style="margin: 0 0 24px;"><?= esc(lang('Orders.mail.confirmation.intro')); ?></p>
<?= $this->include('IgniterShop\Orders\Views\Email\_progress'); ?>

<?php if ($instructions !== null) : ?>
    <?= $this->include('IgniterShop\Orders\Views\Email\_payment_instructions'); ?>
<?php endif; ?>

<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%;">
    <?php foreach ($items as $item) : ?>
        <tr>
            <td style="<?= $cell; ?>">
                <?php if (isset($itemImages[$item->id])) : ?>
                    <table role="presentation" border="0" cellpadding="0" cellspacing="0"><tr>
                        <td valign="top" style="padding: 0 12px 0 0;"><img src="<?= esc($itemImages[$item->id], 'attr'); ?>" width="<?= esc((string) $imageWidth, 'attr'); ?>" alt="" style="display: block; width: <?= esc((string) $imageWidth, 'attr'); ?>px; height: auto; border: 0; border-radius: 6px;"></td>
                        <td valign="top" style="<?= $text; ?>">
                <?php endif; ?>
                <?= esc($item->name); ?><?php if ($item->variant_label !== null) : ?> <span style="color: #57534e;">(<?= esc($item->variant_label); ?>)</span><?php endif; ?>
                <span style="color: #57534e;">× <?= esc((string) $item->quantity); ?></span>
                <?php if ($item->personalization !== null) : ?>
                    <br><span style="color: #57534e; font-size: 13px;"><?= esc(lang('Orders.fields.personalization')); ?>: <?= nl2br(esc($item->personalization)); ?></span>
                <?php endif; ?>
                <?= slot('orders.mail.item', ['order' => $order, 'item' => $item]); ?>
                <?php if (isset($itemImages[$item->id])) : ?>
                        </td>
                    </tr></table>
                <?php endif; ?>
            </td>
            <td style="<?= $right; ?>"><?= esc($money($item->line_total_gross)); ?></td>
        </tr>
    <?php endforeach; ?>
    <tr>
        <td style="<?= $cell; ?>"><?= esc(lang('Orders.fields.shipping')); ?> (<?= esc($order->shipping_method_name); ?>)</td>
        <td style="<?= $right; ?>"><?= esc($order->shipping_gross > 0 ? $money($order->shipping_gross) : lang('Orders.fields.free')); ?></td>
    </tr>
    <?php if ($order->payment_fee_gross > 0) : ?>
        <tr>
            <td style="<?= $cell; ?>"><?= esc(lang('Orders.fields.payment_fee')); ?> (<?= esc($order->payment_method_name); ?>)</td>
            <td style="<?= $right; ?>"><?= esc($money($order->payment_fee_gross)); ?></td>
        </tr>
    <?php endif; ?>
    <?php if ($order->discount_gross > 0) : ?>
        <tr>
            <td style="<?= $cell; ?>"><?= esc(lang('Orders.fields.discount')); ?></td>
            <td style="<?= $right; ?>">−<?= esc($money($order->discount_gross)); ?></td>
        </tr>
    <?php endif; ?>
    <tr>
        <td style="<?= $cell; ?> font-weight: bold;"><?= esc(lang('Orders.fields.total')); ?></td>
        <td style="<?= $right; ?> font-weight: bold;"><?= esc($money($order->total_gross)); ?></td>
    </tr>
    <?php if ($order->sellerIsVatPayer()) : ?>
        <tr>
            <td style="<?= $cell; ?> color: #57534e;"><?= esc(lang('Orders.fields.vat_included')); ?></td>
            <td style="<?= $right; ?> color: #57534e;"><?= esc($money($order->total_vat)); ?></td>
        </tr>
    <?php endif; ?>
</table>
<?php if (! $order->sellerIsVatPayer()) : ?>
    <p style="margin: 12px 0 0; font-size: 14px; line-height: 20px; color: #57534e;" data-not-vat-payer><?= esc(lang('Orders.notVatPayer')); ?></p>
<?php endif; ?>

<p style="margin: 24px 0 0; font-size: 14px; line-height: 20px; color: #57534e;">
    <?= esc(lang('Orders.fields.payment_method')); ?>: <?= esc($order->payment_method_name); ?>
</p>
<?= $this->include('IgniterShop\Orders\Views\Email\_pickup_point'); ?>
<?= $this->endSection(); ?>
