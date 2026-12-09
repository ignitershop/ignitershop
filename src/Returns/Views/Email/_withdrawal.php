<?php

/**
 * The content of a withdrawal, for the e-mails.
 *
 * @var \IgniterShop\Returns\Entities\Withdrawal $record
 * @var \IgniterShop\Orders\Entities\Order       $order
 * @var string|null                          $iban   masked
 * @var string                               $locale
 * @var array{items: int, shipping: int, total: int}|null $refund what the withdrawal refunds (WithdrawalRefund)
 */
$label = 'margin: 0; color: #57534e; font-size: 14px;';
$mailFont = config('Mail')->emailTheme()['font'];
?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; margin: 0 0 16px; background-color: #fafaf9; border: 1px solid #e7e5e4; border-radius: 8px;" data-withdrawal-details>
    <tr>
        <td style="padding: 16px; font-family: <?= $mailFont; ?>; font-size: 14px; line-height: 20px; color: #1c1917;">
            <p style="<?= $label; ?>"><?= esc(lang('Returns.fields.order')); ?>: <strong><?= esc($order->number); ?></strong></p>
            <p style="<?= $label; ?>"><?= esc(lang('Returns.fields.customer')); ?>: <strong><?= esc($record->name); ?></strong>, <?= esc($record->email); ?></p>
            <p style="<?= $label; ?>"><?= esc(lang('Returns.fields.submittedAt')); ?>: <strong data-submitted-at><?= esc($record->submitted_at->toLocalizedString(lang('App.formats.dateTimeSeconds'))); ?></strong></p>
            <p style="margin: 12px 0 4px; font-weight: bold;"><?= esc(lang('Returns.fields.items')); ?></p>
            <?php foreach ($record->items as $line) : ?>
                <p style="margin: 0;"><?= esc($line['quantity'] . ' × ' . $line['name']); ?><?php if (($line['variant_label'] ?? null) !== null) : ?> (<?= esc((string) $line['variant_label']); ?>)<?php endif; ?> — <?= esc(format_money((int) $line['unit_price_gross'] * (int) $line['quantity'], $locale)); ?></p>
            <?php endforeach; ?>
            <?php if (($refund ?? null) !== null) : ?>
                <?php if ($refund['shipping'] > 0) : ?>
                    <p style="margin: 0;" data-shipping-refund><?= esc(lang('Returns.fields.shippingRefund', [], $locale) . ' (' . $order->shipping_method_name . ')'); ?> — <?= esc(format_money($refund['shipping'], $locale)); ?></p>
                <?php endif; ?>
                <p style="margin: 8px 0 0;" data-refund-total><span style="color: #57534e;"><?= esc(lang('Returns.fields.refundTotal', [], $locale)); ?>:</span> <strong><?= esc(format_money($refund['total'], $locale)); ?></strong></p>
            <?php endif; ?>
            <?php if ($record->reason !== null) : ?>
                <p style="margin: 12px 0 0;"><span style="color: #57534e;"><?= esc(lang('Returns.fields.reason')); ?>:</span> <?= esc($record->reason); ?></p>
            <?php endif; ?>
            <?php if ($iban !== null) : ?>
                <p style="margin: 12px 0 0;"><span style="color: #57534e;"><?= esc(lang('Returns.fields.iban')); ?>:</span> <?= esc($iban); ?></p>
            <?php endif; ?>
        </td>
    </tr>
</table>
