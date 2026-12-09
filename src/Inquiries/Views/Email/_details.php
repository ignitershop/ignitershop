<?php

/**
 * What was asked for, as a table; the rows of the request's type come
 * between the variant and the quantity.
 *
 * @var \IgniterShop\Inquiries\Entities\Inquiry $inquiry
 * @var bool                                $seller
 */
$rows = [
    lang('Inquiries.fields.type')     => $inquiry->type()->label(),
    lang('Inquiries.fields.number')   => $inquiry->number,
    lang('Inquiries.fields.product')  => $inquiry->product_name ?? lang('Inquiries.admin.general'),
    $inquiry->text('fields.variant') => $inquiry->variant_label,
];

foreach ($inquiry->detailRows() as $detail) {
    $rows[$detail->label] = $detail->value;
}

$rows[lang('Inquiries.fields.quantity')] = (string) $inquiry->quantity;
$rows[$inquiry->text('fields.note')]    = $inquiry->note;

if ($seller) {
    $rows[lang('Inquiries.fields.name')]   = $inquiry->name;
    $rows[lang('Inquiries.fields.email')]  = $inquiry->email;
    $rows[lang('Inquiries.fields.phone')]  = $inquiry->phone;
    $rows[lang('Inquiries.fields.photos')] = (string) count($inquiry->photoPaths());
}
?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; margin: 0 0 16px; font-size: 14px; line-height: 22px;">
    <?php foreach ($rows as $label => $value) : ?>
        <?php if ($value !== null && $value !== '') : ?>
            <tr>
                <td style="padding: 4px 12px 4px 0; color: #57534e; vertical-align: top; white-space: nowrap;"><?= esc((string) $label); ?></td>
                <td style="padding: 4px 0; vertical-align: top;"><?= nl2br(esc($value)); ?></td>
            </tr>
        <?php endif; ?>
    <?php endforeach; ?>
</table>
