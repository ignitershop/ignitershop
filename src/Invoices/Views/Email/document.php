<?php

/**
 * @var \IgniterShop\Invoices\Entities\Invoice $invoice
 * @var \IgniterShop\Orders\Entities\Order     $order
 * @var string                             $total
 */
?>
<?= $this->extend('IgniterShop\Orders\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Invoices.mail.' . $invoice->type . '.heading', [$invoice->number])); ?></h1>
<?php if (! $invoice->isCreditNote()) : ?>
    <?= $this->include('IgniterShop\Orders\Views\Email\_progress'); ?>
<?php endif; ?>
<p style="margin: 0;"><?= esc(lang('Invoices.mail.' . $invoice->type . '.body', [$order->number, $total])); ?></p>
<?= $this->endSection(); ?>
