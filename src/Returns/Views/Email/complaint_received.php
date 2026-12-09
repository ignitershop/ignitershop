<?php

/**
 * Confirmation of the complaint to the customer, with the handling
 * deadline.
 *
 * @var \IgniterShop\Returns\Entities\Complaint $record
 * @var \IgniterShop\Orders\Entities\Order      $order
 * @var int                                 $complaintDays
 */
?>
<?= $this->extend('IgniterShop\Returns\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Returns.mail.complaint.received.heading', [$record->number])); ?></h1>
<p style="margin: 0 0 16px;"><?= esc(lang('Returns.mail.complaint.received.intro')); ?></p>
<?= $this->include('IgniterShop\Returns\Views\Email\_complaint'); ?>
<p style="margin: 0;" data-due-at><?= esc(lang('Returns.mail.complaint.received.deadline', [$record->due_at->toLocalizedString(lang('App.formats.date')), $complaintDays])); ?></p>
<?= $this->endSection(); ?>
