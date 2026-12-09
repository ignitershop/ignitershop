<?php

/**
 * @var \IgniterShop\Orders\Entities\Order $order
 */
?>
<?= $this->extend('IgniterShop\Orders\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Orders.mail.shipped.heading', [$order->number])); ?></h1>
<?= $this->include('IgniterShop\Orders\Views\Email\_progress'); ?>
<p style="margin: 0;"><?= esc(lang('Orders.mail.shipped.body', [$order->shipping_method_name])); ?></p>
<?php if ($order->tracking_number !== null) : ?>
    <p style="margin: 16px 0 0;" data-tracking>
        <?= esc(lang('Orders.fields.tracking_number')); ?>: <strong><?= esc($order->tracking_number); ?></strong>
        <?php if ($order->tracking_url !== null) : ?>
            <br><a href="<?= esc($order->tracking_url, 'attr'); ?>" style="color: #1c1917;"><?= esc(lang('Orders.mail.shipped.track')); ?></a>
        <?php endif; ?>
    </p>
<?php endif; ?>
<?= $this->include('IgniterShop\Orders\Views\Email\_pickup_point'); ?>
<?= $this->endSection(); ?>
