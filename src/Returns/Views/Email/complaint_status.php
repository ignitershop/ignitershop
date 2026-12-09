<?php

/**
 * The customer's complaint changed status. For a resolved or rejected
 * complaint this is the document of how it was handled.
 *
 * @var \IgniterShop\Returns\Entities\Complaint $record
 * @var \IgniterShop\Orders\Entities\Order      $order
 */
?>
<?= $this->extend('IgniterShop\Returns\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Returns.mail.complaint.status.heading', [$record->number])); ?></h1>
<p style="margin: 0 0 16px;" data-status><?= esc(lang('Returns.mail.complaint.status.' . $record->status)); ?></p>
<?php if ($record->resolution !== null) : ?>
    <p style="margin: 0 0 16px; white-space: pre-line;" data-resolution><strong><?= esc(lang('Returns.fields.resolution')); ?>:</strong> <?= esc($record->resolution); ?></p>
<?php endif; ?>
<?php if ($record->resolved_at !== null) : ?>
    <p style="margin: 0 0 16px;"><?= esc(lang('Returns.fields.resolvedAt')); ?>: <?= esc($record->resolved_at->toLocalizedString(lang('App.formats.date'))); ?></p>
<?php endif; ?>
<?= $this->include('IgniterShop\Returns\Views\Email\_complaint'); ?>
<?= $this->endSection(); ?>
