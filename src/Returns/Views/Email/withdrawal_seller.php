<?php

/**
 * Notification to the seller about a new withdrawal.
 *
 * @var \IgniterShop\Returns\Entities\Withdrawal $record
 * @var \IgniterShop\Orders\Entities\Order       $order
 */
?>
<?= $this->extend('IgniterShop\Returns\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Returns.mail.withdrawal.seller.heading', [$order->number])); ?></h1>
<?= $this->include('IgniterShop\Returns\Views\Email\_withdrawal'); ?>
<?= $this->endSection(); ?>
