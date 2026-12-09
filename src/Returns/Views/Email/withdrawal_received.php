<?php

/**
 * Confirmation of the withdrawal to the customer, sent at once (durable
 * medium): what was withdrawn, and when the shop received it.
 *
 * @var \IgniterShop\Returns\Entities\Withdrawal $record
 * @var \IgniterShop\Orders\Entities\Order       $order
 * @var int                                  $goodsReturnDays
 * @var int                                  $refundDays
 */
?>
<?= $this->extend('IgniterShop\Returns\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Returns.mail.withdrawal.received.heading', [$order->number])); ?></h1>
<p style="margin: 0 0 16px;"><?= esc(lang('Returns.mail.withdrawal.received.intro', [$record->submitted_at->toLocalizedString(lang('App.formats.date')), $record->submitted_at->toLocalizedString(lang('App.formats.timeSeconds'))])); ?></p>
<?= $this->include('IgniterShop\Returns\Views\Email\_withdrawal'); ?>
<p style="margin: 0;"><?= esc(lang('Returns.mail.withdrawal.received.next', [$goodsReturnDays, $refundDays])); ?></p>
<?= $this->endSection(); ?>
