<?php

/**
 * Shipping and payment choice. Changing either posts the form to
 * checkout/methods (htmx), which saves the choice on the cart and returns
 * this block again, with only the payment methods allowed with the chosen
 * shipping, plus the order summary out of band.
 *
 * @var array<string, string>                      $form
 * @var array<string, string>                      $errors
 * @var list<\IgniterShop\Shipping\Data\ShippingQuote> $shippingOptions
 * @var list<\IgniterShop\Payments\Data\PaymentOption> $paymentOptions  only those allowed with the chosen shipping
 * @var string|null                                $methodsMessage
 */
$choice    = 'mt-3 flex cursor-pointer items-start justify-between gap-4 rounded-card border-2 border-line bg-surface px-4 py-3 transition hover:border-control has-checked:border-accent has-checked:shadow-[4px_4px_0_var(--color-offset)] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink';
$config    = config('Checkout');
$logoBase  = base_url('assets/vendor/tabler/payments/');
$isChecked = static fn (string $name, string $value): string => ($form[$name] ?? '') === $value ? ' checked' : '';
?>
<div id="checkout-methods" class="space-y-10" hx-post="<?= esc(url_to('checkout-methods'), 'attr'); ?>" hx-trigger="change" hx-target="this" hx-swap="outerHTML">
    <?php if (($methodsMessage ?? null) !== null) : ?>
        <p role="status" class="alert alert-warning"><?= esc($methodsMessage); ?></p>
    <?php endif; ?>

    <fieldset>
        <legend class="mb-1 font-bold"><?= esc(lang('Checkout.fields.shipping_method_code')); ?></legend>
        <?php foreach ($shippingOptions as $option) : ?>
            <label class="<?= $choice; ?>">
                <input type="radio" id="checkout-shipping-method-<?= esc($option->code, 'attr'); ?>" name="shipping_method_code" value="<?= esc($option->code, 'attr'); ?>" class="sr-only"<?= $isChecked('shipping_method_code', $option->code); ?>>
                <span>
                    <span class="block font-bold"><?= esc($option->name); ?></span>
                    <?php if ($option->description !== null) : ?>
                        <span class="block text-sm text-ink-muted"><?= esc($option->description); ?></span>
                    <?php endif; ?>
                </span>
                <span class="font-bold whitespace-nowrap"><?= esc($option->isFree() ? lang('Checkout.free') : format_money($option->priceGross)); ?></span>
            </label>
        <?php endforeach; ?>
        <?php if (isset($errors['shipping_method_code'])) : ?>
            <p class="field-error"><?= esc($errors['shipping_method_code']); ?></p>
        <?php endif; ?>
        <?php foreach ($shippingOptions as $option) : ?>
            <?php if ($option->requiresPickupPoint() && ($form['shipping_method_code'] ?? '') === $option->code) : ?>
                <?= view_cell('IgniterShop\Checkout\Cells\PickupPointCell::checkout', ['methodCode' => $option->code, 'errors' => array_intersect_key($errors, ['pickup_point' => true])]); ?>
            <?php endif; ?>
        <?php endforeach; ?>
    </fieldset>

    <fieldset>
        <legend class="mb-1 font-bold"><?= esc(lang('Checkout.fields.payment_method_code')); ?></legend>
        <?php if ($paymentOptions === []) : ?>
            <p class="text-sm text-ink-muted"><?= esc(lang('Checkout.noPayment')); ?></p>
        <?php endif; ?>
        <?php foreach ($paymentOptions as $option) : ?>
            <label class="<?= $choice; ?>">
                <input type="radio" id="checkout-payment-method-<?= esc($option->code, 'attr'); ?>" name="payment_method_code" value="<?= esc($option->code, 'attr'); ?>" class="sr-only"<?= $isChecked('payment_method_code', $option->code); ?>>
                <span>
                    <span class="block font-bold"><?= esc($option->name); ?></span>
                    <?php if ($option->description !== null) : ?>
                        <span class="block text-sm text-ink-muted"><?= esc($option->description); ?></span>
                    <?php endif; ?>
                    <?php if ($option->isOnline) : ?>
                        <span class="mt-2 flex flex-wrap gap-1">
                            <?php foreach ($config->onlinePaymentLogos as $logo) : ?>
                                <img src="<?= esc($logoBase . $logo . '.svg', 'attr'); ?>" alt="" width="34" height="22" class="h-[22px] w-auto rounded-[3px] border border-line bg-white" loading="lazy">
                            <?php endforeach; ?>
                        </span>
                    <?php endif; ?>
                </span>
                <span class="flex shrink-0 flex-col items-end gap-2">
                    <?php if ($option->feeGross > 0) : ?><span class="font-bold whitespace-nowrap"><?= esc(format_money($option->feeGross)); ?></span><?php endif; ?>
                    <?php if (! $option->isOnline && isset($config->paymentIcons[$option->code])) : ?>
                        <?= icon($config->paymentIcons[$option->code], 'size-6 text-ink-muted'); ?>
                    <?php endif; ?>
                </span>
            </label>
        <?php endforeach; ?>
        <?php if (isset($errors['payment_method_code'])) : ?>
            <p class="field-error"><?= esc($errors['payment_method_code']); ?></p>
        <?php endif; ?>
    </fieldset>
</div>
