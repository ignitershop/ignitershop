<?php

/**
 * The pickup point the parcel goes to, when the order has one.
 *
 * @var \IgniterShop\Orders\Entities\Order $order
 */
$pickupPoint = $order->pickupPoint();
?>
<?php if ($pickupPoint !== null) : ?>
    <p style="margin: 16px 0 0; font-size: 14px; line-height: 20px;" data-pickup-point>
        <?= esc(lang('Orders.fields.pickup_point')); ?>: <strong><?= esc($pickupPoint->name); ?></strong><br>
        <?= esc($pickupPoint->addressLine()); ?>
    </p>
<?php endif; ?>
