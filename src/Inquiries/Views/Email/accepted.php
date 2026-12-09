<?php

/**
 * The customer accepted the quote, to the seller.
 *
 * @var \IgniterShop\Inquiries\Entities\Inquiry $inquiry
 */
?>
<?= $this->extend('IgniterShop\Inquiries\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc($inquiry->text('mail.accepted.heading', [$inquiry->number])); ?></h1>
<p style="margin: 0 0 16px;"><?= esc($inquiry->text('mail.accepted.intro')); ?></p>
<?= $this->include('IgniterShop\Inquiries\Views\Email\_details'); ?>
<p style="margin: 0;"><?= esc(lang('Inquiries.quote.total')); ?>: <strong><?= esc(format_money($inquiry->totalGross())); ?></strong></p>
<?= $this->endSection(); ?>
