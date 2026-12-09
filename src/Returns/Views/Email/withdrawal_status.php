<?php

/**
 * The customer's withdrawal changed status.
 *
 * @var \IgniterShop\Returns\Entities\Withdrawal $record
 * @var \IgniterShop\Orders\Entities\Order       $order
 */
?>
<?= $this->extend('IgniterShop\Returns\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Returns.mail.withdrawal.status.heading', [$order->number])); ?></h1>
<p style="margin: 0 0 16px;" data-status><?= esc(lang('Returns.mail.withdrawal.status.' . $record->status)); ?></p>
<?php if ($record->resolution !== null) : ?>
    <p style="margin: 0 0 16px; white-space: pre-line;" data-resolution><?= esc($record->resolution); ?></p>
<?php endif; ?>
<?= $this->include('IgniterShop\Returns\Views\Email\_withdrawal'); ?>
<?= $this->endSection(); ?>
