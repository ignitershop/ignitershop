<?php

/**
 * The pickup point of the checkout, for any carrier. The carrier's picker
 * posts the chosen point to checkout/pickup-point, which answers with this
 * block again (the picker swaps the element marked
 * data-pickup-point-picker).
 *
 * @var string                                      $carrier name of the carrier
 * @var \IgniterShop\Shipping\Data\PickupPoint|null     $point
 * @var array<string, string>                       $errors
 * @var string                                      $picker  the carrier's picker, escaped by its own view
 */
?>
<div id="checkout-pickup-point" class="mt-4 rounded-md border border-stone-300 p-4 text-sm" data-pickup-point-picker>
    <p class="font-medium"><?= esc(lang('Checkout.pickupPoint.title', [$carrier])); ?></p>

    <?php if ($point !== null) : ?>
        <p class="mt-1" data-pickup-point-chosen>
            <?= esc($point->name); ?><br>
            <span class="text-stone-600"><?= esc($point->addressLine()); ?></span>
        </p>
    <?php else : ?>
        <p class="mt-1 text-stone-600"><?= esc(lang('Checkout.pickupPoint.none')); ?></p>
    <?php endif; ?>

    <?php foreach ($errors as $error) : ?>
        <p class="mt-2 text-red-700" role="alert"><?= esc($error); ?></p>
    <?php endforeach; ?>
    <noscript><p class="mt-2 text-stone-600"><?= esc(lang('Checkout.pickupPoint.noScript')); ?></p></noscript>

    <?= $picker; ?>
</div>
