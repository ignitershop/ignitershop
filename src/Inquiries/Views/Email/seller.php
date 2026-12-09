<?php

/**
 * A new request, to the seller.
 *
 * @var \IgniterShop\Inquiries\Entities\Inquiry $inquiry
 */
?>
<?= $this->extend('IgniterShop\Inquiries\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc($inquiry->text('mail.seller.heading', [$inquiry->number])); ?></h1>
<?= $this->include('IgniterShop\Inquiries\Views\Email\_details'); ?>
<?= $this->endSection(); ?>
