<?php

/**
 * The content of a complaint, for the e-mails.
 *
 * @var \IgniterShop\Returns\Entities\Complaint $record
 * @var \IgniterShop\Orders\Entities\Order      $order
 */
$label = 'margin: 0; color: #57534e; font-size: 14px;';
$mailFont = config('Mail')->emailTheme()['font'];
?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; margin: 0 0 16px; background-color: #fafaf9; border: 1px solid #e7e5e4; border-radius: 8px;" data-complaint-details>
    <tr>
        <td style="padding: 16px; font-family: <?= $mailFont; ?>; font-size: 14px; line-height: 20px; color: #1c1917;">
            <p style="<?= $label; ?>"><?= esc(lang('Returns.fields.number')); ?>: <strong><?= esc($record->number); ?></strong></p>
            <p style="<?= $label; ?>"><?= esc(lang('Returns.fields.order')); ?>: <strong><?= esc($order->number); ?></strong></p>
            <p style="<?= $label; ?>"><?= esc(lang('Returns.fields.customer')); ?>: <strong><?= esc($record->name); ?></strong>, <?= esc($record->email); ?></p>
            <p style="<?= $label; ?>"><?= esc(lang('Returns.fields.submittedAt')); ?>: <strong><?= esc($record->submitted_at->toLocalizedString(lang('App.formats.dateTime'))); ?></strong></p>
            <p style="<?= $label; ?>"><?= esc(lang('Returns.fields.item')); ?>: <strong><?= esc($record->item_name . ($record->variant_label !== null ? ' (' . $record->variant_label . ')' : '')); ?></strong></p>
            <p style="<?= $label; ?>"><?= esc(lang('Returns.fields.desiredResolution')); ?>: <strong><?= esc($record->desiredResolution()->label()); ?></strong></p>
            <p style="margin: 12px 0 0; white-space: pre-line;"><span style="color: #57534e;"><?= esc(lang('Returns.fields.description')); ?>:</span> <?= esc($record->description); ?></p>
        </td>
    </tr>
</table>
