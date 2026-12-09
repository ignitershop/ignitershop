<?php

/**
 * Notification to the seller about a new complaint.
 *
 * @var \IgniterShop\Returns\Entities\Complaint $record
 * @var \IgniterShop\Orders\Entities\Order      $order
 */
?>
<?= $this->extend('IgniterShop\Returns\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Returns.mail.complaint.seller.heading', [$record->number])); ?></h1>
<?= $this->include('IgniterShop\Returns\Views\Email\_complaint'); ?>
<p style="margin: 0;"><?= esc(lang('Returns.mail.complaint.seller.deadline', [$record->due_at->toLocalizedString(lang('App.formats.date'))])); ?></p>
<?= $this->endSection(); ?>
