<?php

use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;

/**
 * The action buttons of the admin order detail, one per allowed change
 * (IgniterShop\Orders\ViewModels\OrderActions). htmx swaps this card with
 * the answer and the page reloads its other parts on `order-changed`;
 * without JavaScript each form posts and the detail is reloaded.
 *
 * @var \IgniterShop\Orders\Entities\Order            $order
 * @var \IgniterShop\Orders\ViewModels\OrderActions   $actions
 */
$statusUrl  = url_to('admin-order-status', $order->id);
$paymentUrl = url_to('admin-order-payment', $order->id);
?>
<div class="card" id="order-actions" data-order-actions>
    <div class="card-header"><h3 class="card-title"><?= lang('Orders.admin.actions'); ?></h3></div>
    <div class="card-body">
        <?php if ($actions->isEmpty()): ?>
            <p class="text-secondary mb-0" data-no-actions><?= lang('Orders.admin.actionsNone'); ?></p>
        <?php else: ?>
            <div class="d-grid gap-2">
                <?php // When the payment is the primary step it comes first. ?>
                <?php foreach ($actions->primary instanceof PaymentStatus ? ['payments', 'statuses'] : ['statuses', 'payments'] as $group): ?>
                    <?php if ($group === 'statuses'): ?>
                    <?php foreach ($actions->statuses as $status): ?>
                        <form method="post" action="<?= $statusUrl; ?>" hx-post="<?= $statusUrl; ?>" hx-target="#order-actions" hx-swap="outerHTML" hx-disabled-elt="find button[type=submit]" data-status-action="<?= esc($status->value, 'attr'); ?>">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="status" value="<?= esc($status->value, 'attr'); ?>">
                            <button type="submit" class="btn w-100<?= $actions->isPrimary($status) ? ' btn-primary' : ''; ?>"><?= lang('Orders.admin.transitions.' . $status->value); ?></button>
                            <?php if ($status === Status::Shipped): ?>
                                <details class="form-advanced mt-2 mb-0" data-ship-details>
                                    <summary><?= lang('Orders.admin.shipDetails'); ?></summary>
                                    <div class="form-advanced-body pb-2">
                                        <p class="form-hint mb-1" id="ship-tracking-hint"><?= lang('Orders.admin.trackingHint'); ?></p>
                                        <div class="mb-2">
                                            <label class="form-label" for="ship-tracking-number"><?= lang('Orders.fields.tracking_number'); ?></label>
                                            <input type="text" id="ship-tracking-number" name="tracking_number" maxlength="64" class="form-control" value="<?= esc((string) $order->tracking_number, 'attr'); ?>" placeholder="<?= esc(lang('Orders.placeholders.tracking_number'), 'attr'); ?>" aria-describedby="ship-tracking-hint">
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label" for="ship-tracking-url"><?= lang('Orders.fields.tracking_url'); ?></label>
                                            <input type="url" id="ship-tracking-url" name="tracking_url" maxlength="500" class="form-control" value="<?= esc((string) $order->tracking_url, 'attr'); ?>" placeholder="<?= esc(lang('Orders.placeholders.tracking_url'), 'attr'); ?>" aria-describedby="ship-tracking-hint">
                                        </div>
                                        <div>
                                            <label class="form-label" for="ship-note"><?= lang('Orders.fields.note'); ?></label>
                                            <input type="text" id="ship-note" name="note" maxlength="500" class="form-control" placeholder="<?= esc(lang('Orders.placeholders.note'), 'attr'); ?>">
                                        </div>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </form>
                    <?php endforeach; ?>
                    <?php else: ?>
                    <?php foreach ($actions->payments as $payment): ?>
                        <form method="post" action="<?= $paymentUrl; ?>" hx-post="<?= $paymentUrl; ?>" hx-target="#order-actions" hx-swap="outerHTML" hx-disabled-elt="find button[type=submit]" data-payment-action="<?= esc($payment->value, 'attr'); ?>">
                            <?= csrf_field(); ?>
                            <input type="hidden" name="payment_status" value="<?= esc($payment->value, 'attr'); ?>">
                            <button type="submit" class="btn w-100<?= $actions->isPrimary($payment) ? ' btn-primary' : ''; ?>"><?= lang('Orders.admin.paymentTransitions.' . $payment->value); ?></button>
                        </form>
                    <?php endforeach; ?>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($actions->canCancel): ?>
                    <form method="post" action="<?= $statusUrl; ?>" hx-post="<?= $statusUrl; ?>" hx-target="#order-actions" hx-swap="outerHTML" hx-disabled-elt="find button[type=submit]"
                          hx-confirm="<?= esc(lang('Orders.admin.confirmCancel', [$order->number]), 'attr'); ?>" class="mt-2" data-status-action="cancelled">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="status" value="<?= esc(Status::Cancelled->value, 'attr'); ?>">
                        <button type="submit" class="btn btn-outline-danger w-100"><?= icon('x'); ?><?= lang('Orders.admin.transitions.cancelled'); ?></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
