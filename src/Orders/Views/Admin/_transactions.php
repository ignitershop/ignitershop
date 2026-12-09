<?php

use IgniterShop\Catalog\Libraries\Money;

/**
 * Online payments and refunds of the order, the refund form and the
 * status check.
 *
 * @var \IgniterShop\Orders\Entities\Order                     $order
 * @var list<\IgniterShop\Orders\Entities\PaymentTransaction> $transactions
 * @var array<int, int>                                    $refundable
 * @var array<int, string>                                 $staff
 */
?>
<div class="card mt-3" data-online-payments>
    <div class="card-header">
        <h3 class="card-title"><?= lang('Orders.transaction.title'); ?></h3>
        <div class="card-actions">
            <form method="post" action="<?= url_to('admin-order-payment-sync', $order->id); ?>">
                <?= csrf_field(); ?>
                <button type="submit" class="btn btn-sm"><?= lang('Orders.online.sync'); ?></button>
            </form>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table card-table">
            <thead>
            <tr>
                <th><?= lang('Orders.fields.type'); ?></th>
                <th><?= lang('Orders.transaction.externalId'); ?></th>
                <th><?= lang('Orders.fields.payment_status'); ?></th>
                <th class="text-end"><?= lang('Orders.fields.amount'); ?></th>
                <th><?= lang('Orders.fields.created_at'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($transactions as $transaction): ?>
                <tr data-transaction="<?= esc((string) $transaction->id, 'attr'); ?>">
                    <td><?= esc(lang('Orders.paymentTypes.' . $transaction->type)); ?></td>
                    <td>
                        <code><?= esc($transaction->external_id ?? '—'); ?></code>
                        <?php if ($transaction->method !== null): ?><div class="text-secondary small"><?= esc($transaction->method); ?></div><?php endif; ?>
                        <?php if ($transaction->note !== null): ?><div class="text-secondary small"><?= esc($transaction->note); ?></div><?php endif; ?>
                        <?php if ($transaction->user_id !== null): ?><div class="text-secondary small"><?= esc($staff[$transaction->user_id] ?? (string) $transaction->user_id); ?></div><?php endif; ?>
                        <?php if ($transaction->error !== null): ?><div class="text-danger small"><?= esc($transaction->error); ?></div><?php endif; ?>
                    </td>
                    <td><?= esc($transaction->statusLabel()); ?><?php if ($transaction->raw_status !== null): ?> <span class="text-secondary small">(<?= esc($transaction->raw_status); ?>)</span><?php endif; ?></td>
                    <td class="text-end"><?= esc(format_money($transaction->amount)); ?> <span class="text-secondary small"><?= esc($transaction->currency); ?></span></td>
                    <td><?= esc((string) $transaction->created_at?->toLocalizedString(lang('App.formats.dateTime'))); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php foreach ($transactions as $transaction): ?>
        <?php if ($transaction->isUnsettledRefund()): ?>
            <form method="post" action="<?= url_to('admin-order-refund-resolve', $order->id, $transaction->id); ?>" class="card-body border-top" data-refund-resolve="<?= esc((string) $transaction->id, 'attr'); ?>">
                <?= csrf_field(); ?>
                <p class="text-warning mb-2"><?= esc(format_money($transaction->amount)); ?>: <?= lang('Orders.refund.unsettled'); ?></p>
                <label class="form-check">
                    <input type="checkbox" class="form-check-input" name="confirm" value="1" required>
                    <span class="form-check-label"><?= lang('Orders.refund.confirmMark'); ?></span>
                </label>
                <button type="submit" name="outcome" value="refunded" class="btn btn-sm"><?= lang('Orders.refund.markRefunded'); ?></button>
                <button type="submit" name="outcome" value="failed" class="btn btn-sm"><?= lang('Orders.refund.markFailed'); ?></button>
            </form>
        <?php endif; ?>
        <?php if (($refundable[$transaction->id] ?? 0) > 0): ?>
            <form method="post" action="<?= url_to('admin-order-refund', $order->id); ?>" class="card-body border-top" data-refund-form>
                <?= csrf_field(); ?>
                <input type="hidden" name="transaction_id" value="<?= esc((string) $transaction->id, 'attr'); ?>">
                <h4><?= esc(lang('Orders.refund.title', [(string) $transaction->external_id])); ?></h4>
                <p class="text-secondary small"><?= esc(lang('Orders.refund.help', [format_money($refundable[$transaction->id])])); ?></p>
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label" for="refund-amount-<?= esc((string) $transaction->id, 'attr'); ?>"><?= lang('Orders.refund.amountLabel'); ?> (<?= esc(currency_symbol()); ?>)</label>
                        <input type="text" inputmode="decimal" class="form-control" id="refund-amount-<?= esc((string) $transaction->id, 'attr'); ?>" name="amount" placeholder="<?= esc(Money::toEuros($refundable[$transaction->id]), 'attr'); ?>" maxlength="12">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="refund-note-<?= esc((string) $transaction->id, 'attr'); ?>"><?= lang('Orders.fields.note'); ?></label>
                        <input type="text" class="form-control" id="refund-note-<?= esc((string) $transaction->id, 'attr'); ?>" name="note" maxlength="500" placeholder="<?= esc(lang('Orders.placeholders.refund_note'), 'attr'); ?>">
                    </div>
                </div>
                <label class="form-check mt-2">
                    <input type="checkbox" class="form-check-input" name="confirm" value="1" required>
                    <span class="form-check-label"><?= lang('Orders.refund.confirm'); ?></span>
                </label>
                <button type="submit" class="btn btn-danger mt-2"><?= lang('Orders.refund.submit'); ?></button>
            </form>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
