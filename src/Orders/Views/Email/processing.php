<?php

/**
 * Sent when an order moves to processing, if Orders::$statusMails lists it
 * (off by default).
 *
 * @var \IgniterShop\Orders\Entities\Order $order
 */
$timing = trim(lang('Orders.mail.processing.timing'));
?>
<?= $this->extend('IgniterShop\Orders\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Orders.mail.processing.heading', [$order->number])); ?></h1>
<?= $this->include('IgniterShop\Orders\Views\Email\_progress'); ?>
<p style="margin: 0;"><?= esc(lang('Orders.mail.processing.body')); ?></p>
<?php if ($timing !== '' && $timing !== 'Orders.mail.processing.timing') : ?>
    <p style="margin: 12px 0 0;" data-processing-timing><?= esc($timing); ?></p>
<?php endif; ?>
<?= $this->endSection(); ?>
