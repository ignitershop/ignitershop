<?php

/**
 * The seller declined the request, to the customer.
 *
 * @var \IgniterShop\Inquiries\Entities\Inquiry $inquiry
 */
?>
<?= $this->extend('IgniterShop\Inquiries\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc($inquiry->text('mail.declined.heading', [$inquiry->number])); ?></h1>
<p style="margin: 0 0 16px;"><?= esc($inquiry->text('mail.declined.intro')); ?></p>
<?php if ($inquiry->decline_message !== null) : ?>
    <p style="margin: 0 0 16px; white-space: pre-line;" data-decline-message><?= esc($inquiry->decline_message); ?></p>
<?php endif; ?>
<?= $this->include('IgniterShop\Inquiries\Views\Email\_details'); ?>
<?= $this->endSection(); ?>
