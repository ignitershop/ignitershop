<?php

/**
 * A fresh link to the order, asked for on the page of an expired one.
 *
 * @var \IgniterShop\Orders\Entities\Order $order
 * @var int|null                           $lifetimeDays
 */
?>
<?= $this->extend('IgniterShop\Orders\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Orders.mail.link.heading', [$order->number])); ?></h1>
<p style="margin: 0;"><?= esc(lang('Orders.mail.link.body')); ?></p>
<?php if ($lifetimeDays !== null && $lifetimeDays > 0): ?>
<p style="margin: 16px 0 0;"><?= esc(lang('Orders.mail.link.validity', [$lifetimeDays])); ?></p>
<?php endif; ?>
<p style="margin: 16px 0 0;"><?= esc(lang('Orders.mail.link.notYou')); ?></p>
<?= $this->endSection(); ?>
