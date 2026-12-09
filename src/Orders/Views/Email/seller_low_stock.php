<?php

/**
 * @var \IgniterShop\Orders\Entities\Order                     $order
 * @var list<array{sku: string, name: string, stock: int}> $variants
 */
?>
<?= $this->extend('IgniterShop\Orders\Views\Email\seller_layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Orders.sellerMail.low-stock.heading')); ?></h1>
<p style="margin: 0 0 16px;"><?= esc(lang('Orders.sellerMail.low-stock.intro', [$order->number])); ?></p>
<ul style="margin: 0; padding-left: 20px;">
    <?php foreach ($variants as $variant) : ?>
        <li><?= esc($variant['name']); ?> (<?= esc($variant['sku']); ?>): <strong><?= esc(lang('Orders.sellerMail.low-stock.left', [$variant['stock']])); ?></strong></li>
    <?php endforeach; ?>
</ul>
<?= $this->endSection(); ?>
