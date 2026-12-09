<?php

/**
 * @var \IgniterShop\Orders\Entities\Order $order
 */
?>
<?= $this->extend('IgniterShop\Orders\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Orders.mail.cancelled.heading', [$order->number])); ?></h1>
<p style="margin: 0;"><?= esc(lang($order->isPaid() ? 'Orders.mail.cancelled.bodyPaid' : 'Orders.mail.cancelled.body')); ?></p>
<?= $this->endSection(); ?>
