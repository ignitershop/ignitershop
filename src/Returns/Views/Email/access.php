<?php

/**
 * The signed link to the withdrawal or complaint form, sent to the order's
 * e-mail after someone looked the order up by its number and e-mail.
 *
 * @var string                             $kind  withdrawal | complaint
 * @var \IgniterShop\Orders\Entities\Order $order
 */
?>
<?= $this->extend('IgniterShop\Returns\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Returns.mail.access.' . $kind . '.heading', [$order->number])); ?></h1>
<p style="margin: 0 0 16px;"><?= esc(lang('Returns.mail.access.intro', [$order->number])); ?></p>
<p style="margin: 0;"><?= esc(lang('Returns.mail.access.ignore')); ?></p>
<?= $this->endSection(); ?>
