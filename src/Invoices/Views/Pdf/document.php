<?php

/**
 * The invoice or credit note for dompdf: plain, inline-styled HTML built
 * from the snapshot only.
 *
 * @var \IgniterShop\Invoices\Entities\Invoice $invoice
 * @var array<string, mixed>               $data
 * @var string                             $locale
 * @var array<string, mixed>               $theme    the PDF theme (Config\Invoices::pdfTheme()): colours, fonts and logo size
 * @var string|null                        $logo     the logo as a data URI
 * @var bool                               $vatPayer
 * @var \IgniterShop\Payments\Data\PaymentQr|null $qr       payment QR code of an unpaid bank transfer invoice
 * @var string|null                        $qrImage  its PNG as a data URI
 */
$seller    = (array) ($data['seller'] ?? []);
$buyer     = (array) ($data['buyer'] ?? []);
$payment   = (array) ($data['payment'] ?? []);
$totals    = (array) ($data['totals'] ?? []);
$lines     = (array) ($data['lines'] ?? []);
$breakdown = (array) ($data['vat_breakdown'] ?? []);
$preceding = is_array($data['preceding_invoice'] ?? null) ? $data['preceding_invoice'] : null;
$t         = static fn (string $key, array $args = []): string => lang('Invoices.pdf.' . $key, $args, $locale);
$money     = static fn (mixed $cents): string => format_money((int) $cents, $locale);
$date      = static fn (mixed $value): string => is_string($value) && $value !== '' ? (string) IntlDateFormatter::formatObject(new DateTimeImmutable($value), lang('App.formats.date', [], $locale), $locale) : '';
$rate      = static fn (mixed $value): string => format_percent(is_scalar($value) ? (string) $value : '0', $locale);
$country   = static fn (array $values): string => \IgniterShop\Core\Libraries\CountryNames::name(is_scalar($values['country_code'] ?? null) ? (string) $values['country_code'] : '', $locale);
$text      = static fn (array $values, string $key): string => is_scalar($values[$key] ?? null) ? (string) $values[$key] : '';
$accent    = (string) $theme['accent'];
$ink       = (string) $theme['text'];
$muted     = (string) $theme['muted'];
$border    = (string) $theme['border'];
$panel     = (string) $theme['panel'];
$family    = static fn (string $name): string => "'" . $name . "', 'DejaVu Sans', sans-serif";
$bodyFont  = $family((string) $theme['pdfFont']);
$titleFont = $family((string) $theme['pdfHeadingFont']);
$cell      = 'padding: 5px 6px; border-bottom: 1px solid ' . $border . ';';
$right     = $cell . ' text-align: right; white-space: nowrap;';
$head      = 'padding: 5px 6px; border-bottom: 2px solid ' . $accent . '; text-align: left; font-weight: bold; font-size: 8pt; color: ' . $muted . ';';
$headRight = $head . ' text-align: right;';
?>
<!DOCTYPE html>
<html lang="<?= esc($locale, 'attr'); ?>">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <title><?= esc($invoice->number); ?></title>
    <style>
        @page { margin: 118pt 40pt 56pt 40pt; }
    </style>
</head>
<body style="font-family: <?= $bodyFont; ?>; font-size: 9pt; color: <?= $ink; ?>;">
    <?php // Fixed: dompdf repeats it in the top margin of every page ?>
    <table style="width: 100%; border-collapse: collapse; table-layout: fixed; position: fixed; top: -94pt; left: 0; right: 0; height: 80pt;" data-page-header>
        <tr>
            <td style="width: 40%; height: 80pt; vertical-align: top; overflow: hidden;">
                <?php if ($logo !== null) : ?>
                    <img src="<?= esc($logo); ?>" alt="<?= esc($text($seller, 'name'), 'attr'); ?>" style="max-width: <?= (int) $theme['logoWidth']; ?>px; max-height: 60px;" data-logo>
                <?php else : ?>
                    <div style="height: 60pt; overflow: hidden; font-family: <?= $titleFont; ?>; font-size: 13pt; font-weight: bold; line-height: 1.2;"><?= esc($text($seller, 'company') !== '' ? $text($seller, 'company') : $text($seller, 'name')); ?></div>
                <?php endif; ?>
            </td>
            <td style="width: 60%; height: 80pt; vertical-align: top; text-align: right; overflow: hidden;">
                <div style="font-family: <?= $titleFont; ?>; font-size: 16pt; font-weight: bold; color: <?= $accent; ?>; white-space: nowrap; overflow: hidden;" data-title><?= esc($t($invoice->isCreditNote() ? 'creditNoteTitle' : 'invoiceTitle', [$invoice->number])); ?></div>
                <?php if ($preceding !== null) : ?>
                    <div style="margin-top: 3px; color: <?= $muted; ?>; white-space: nowrap; overflow: hidden;"><?= esc($t('references', [$text($preceding, 'number'), $date($preceding['issue_date'] ?? '')])); ?></div>
                <?php endif; ?>
                <div style="margin-top: 3px; color: <?= $muted; ?>; white-space: nowrap; overflow: hidden;"><?= esc($t('order', [$text((array) ($data['order'] ?? []), 'number')])); ?></div>
            </td>
        </tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; margin-top: 24px;">
        <tr>
            <?php foreach (['seller' => $seller, 'buyer' => $buyer] as $role => $party) : ?>
                <td style="width: 50%; vertical-align: top; padding-right: 12px;">
                    <div style="font-family: <?= $titleFont; ?>; font-weight: bold; text-transform: uppercase; font-size: 8pt; color: <?= $accent; ?>; border-bottom: 1px solid <?= $border; ?>; padding-bottom: 2px;"><?= esc($t($role)); ?></div>
                    <div style="margin-top: 4px; line-height: 1.4;">
                        <?php if ($text($party, 'company') !== '') : ?><strong><?= esc($text($party, 'company')); ?></strong><br><?php endif; ?>
                        <?php if ($text($party, 'name') !== '') : ?><?= $text($party, 'company') === '' ? '<strong>' . esc($text($party, 'name')) . '</strong>' : esc($text($party, 'name')); ?><br><?php endif; ?>
                        <?php if ($text($party, 'street') !== '') : ?><?= esc($text($party, 'street')); ?><br><?php endif; ?>
                        <?= esc(trim($text($party, 'zip') . ' ' . $text($party, 'city'))); ?><br>
                        <?= esc($country($party)); ?>
                        <?php foreach (['company_id', 'tax_id', 'vat_id'] as $id) : ?>
                            <?php if ($text($party, $id) !== '') : ?><br><?= esc($t($id)); ?>: <?= esc($text($party, $id)); ?><?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($role === 'seller') : ?>
                            <?php if ($text($party, 'email') !== '') : ?><br><?= esc($text($party, 'email')); ?><?php endif; ?>
                            <?php if ($text($party, 'phone') !== '') : ?><br><?= esc($text($party, 'phone')); ?><?php endif; ?>
                        <?php endif; ?>
                    </div>
                </td>
            <?php endforeach; ?>
        </tr>
    </table>

    <?php if (! $vatPayer) : ?>
        <p style="margin-top: 8px;" data-not-vat-payer><?= esc($t('notVatPayer')); ?></p>
    <?php endif; ?>

    <table style="width: 100%; border-collapse: collapse; margin-top: 16px;">
        <tr>
            <td style="width: 50%; vertical-align: top; padding-right: 12px;">
                <table style="border-collapse: collapse;">
                    <tr><td style="padding: 2px 8px 2px 0;"><?= esc($t('issueDate')); ?></td><td><?= esc($date($data['issue_date'] ?? '')); ?></td></tr>
                    <tr><td style="padding: 2px 8px 2px 0;"><?= esc($t('taxPointDate')); ?></td><td><?= esc($date($data['tax_point_date'] ?? '')); ?></td></tr>
                    <tr><td style="padding: 2px 8px 2px 0;"><?= esc($t('dueDate')); ?></td><td><?= esc($date($data['due_date'] ?? '')); ?></td></tr>
                </table>
            </td>
            <td style="width: 50%; vertical-align: top; padding: 8px 10px; background-color: <?= $panel; ?>; border: 1px solid <?= $border; ?>;" data-payment-box>
                <table style="border-collapse: collapse;">
                    <tr><td style="padding: 2px 8px 2px 0;"><?= esc($t('paymentMethod')); ?></td><td><?= esc($text($payment, 'method_name')); ?></td></tr>
                    <tr><td style="padding: 2px 8px 2px 0; font-weight: bold;"><?= esc($t($invoice->isCreditNote() ? 'refund' : 'payable')); ?></td><td style="font-weight: bold; font-size: 11pt; color: <?= $accent; ?>;" data-amount-due><?= esc($money($totals['payable'] ?? 0)); ?></td></tr>
                    <tr><td style="padding: 2px 8px 2px 0;"><?= esc($t('paymentReference')); ?></td><td><?= esc($text($payment, 'reference')); ?></td></tr>
                    <?php if ($text($payment, 'iban') !== '') : ?>
                        <tr><td style="padding: 2px 8px 2px 0;"><?= esc($t('iban')); ?></td><td><?= esc($text($payment, 'iban')); ?></td></tr>
                    <?php endif; ?>
                    <?php if ($text($payment, 'bic') !== '') : ?>
                        <tr><td style="padding: 2px 8px 2px 0;"><?= esc($t('bic')); ?></td><td><?= esc($text($payment, 'bic')); ?></td></tr>
                    <?php endif; ?>
                </table>
                <?php if (($qr ?? null) !== null && ($qrImage ?? null) !== null) : ?>
                    <table style="border-collapse: collapse; margin-top: 8px;" data-payment-qr>
                        <tr>
                            <td style="vertical-align: middle; padding-right: 10px;"><img src="<?= esc($qrImage); ?>" width="90" height="90" alt="<?= esc($qr->label); ?>" style="width: 90px; height: 90px;"></td>
                            <td style="vertical-align: middle; font-size: 8pt; color: <?= $muted; ?>;"><?= esc($qr->caption); ?></td>
                        </tr>
                    </table>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; margin-top: 16px;">
        <thead>
            <tr>
                <th style="<?= $head; ?>">#</th>
                <th style="<?= $head; ?>"><?= esc($t('item')); ?></th>
                <th style="<?= $headRight; ?>"><?= esc($t('quantity')); ?></th>
                <?php if ($vatPayer) : ?>
                    <th style="<?= $headRight; ?>"><?= esc($t('unitPriceNet')); ?></th>
                    <th style="<?= $headRight; ?>"><?= esc($t('unitPriceGross')); ?></th>
                    <th style="<?= $headRight; ?>"><?= esc($t('vatRate')); ?></th>
                    <th style="<?= $headRight; ?>"><?= esc($t('net')); ?></th>
                    <th style="<?= $headRight; ?>"><?= esc($t('vat')); ?></th>
                    <th style="<?= $headRight; ?>"><?= esc($t('gross')); ?></th>
                <?php else : ?>
                    <th style="<?= $headRight; ?>"><?= esc($t('unitPrice')); ?></th>
                    <th style="<?= $headRight; ?>"><?= esc($t('lineTotal')); ?></th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($lines as $line) : ?>
                <?php $line = (array) $line; ?>
                <tr>
                    <td style="<?= $cell; ?>"><?= esc($text($line, 'id')); ?></td>
                    <td style="<?= $cell; ?> width: 100%;">
                        <?= esc($text($line, 'name')); ?>
                        <?php if ($text($line, 'variant_label') !== '') : ?><br><span style="color: <?= $muted; ?>;"><?= esc($text($line, 'variant_label')); ?></span><?php endif; ?>
                        <?php if ($text($line, 'personalization') !== '') : ?><br><span style="color: <?= $muted; ?>;" data-personalization><?= esc($t('personalization')); ?>: <?= nl2br(esc($text($line, 'personalization'))); ?></span><?php endif; ?>
                        <?php if ($text($line, 'sku') !== '') : ?><br><span style="color: <?= $muted; ?>; font-size: 7.5pt;"><?= esc($text($line, 'sku')); ?></span><?php endif; ?>
                    </td>
                    <td style="<?= $right; ?>"><?= esc($text($line, 'quantity')); ?> <?= esc($t('pieces')); ?></td>
                    <?php if ($vatPayer) : ?>
                        <td style="<?= $right; ?>"><?= esc($money($line['unit_price_net'] ?? 0)); ?></td>
                        <td style="<?= $right; ?>"><?= esc($money($line['unit_price_gross'] ?? 0)); ?></td>
                        <td style="<?= $right; ?>"><?= esc($rate($line['vat_rate'] ?? '')); ?></td>
                        <td style="<?= $right; ?>"><?= esc($money($line['net'] ?? 0)); ?></td>
                        <td style="<?= $right; ?>"><?= esc($money($line['vat'] ?? 0)); ?></td>
                        <td style="<?= $right; ?>"><?= esc($money($line['gross'] ?? 0)); ?></td>
                    <?php else : ?>
                        <td style="<?= $right; ?>"><?= esc($money($line['unit_price_gross'] ?? 0)); ?></td>
                        <td style="<?= $right; ?>"><?= esc($money($line['gross'] ?? 0)); ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <table style="width: 100%; border-collapse: collapse; margin-top: 16px; page-break-inside: avoid;">
        <tr>
            <td style="width: 55%; vertical-align: top;">
                <?php if ($vatPayer) : ?>
                    <table style="width: 100%; border-collapse: collapse;" data-vat-breakdown>
                        <thead>
                            <tr>
                                <th style="<?= $head; ?>"><?= esc($t('vatRate')); ?></th>
                                <th style="<?= $headRight; ?>"><?= esc($t('net')); ?></th>
                                <th style="<?= $headRight; ?>"><?= esc($t('vat')); ?></th>
                                <th style="<?= $headRight; ?>"><?= esc($t('gross')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($breakdown as $row) : ?>
                                <?php $row = (array) $row; ?>
                                <tr>
                                    <td style="<?= $cell; ?>"><?= esc($rate($row['rate'] ?? '')); ?></td>
                                    <td style="<?= $right; ?>"><?= esc($money($row['taxable'] ?? 0)); ?></td>
                                    <td style="<?= $right; ?>"><?= esc($money($row['vat'] ?? 0)); ?></td>
                                    <td style="<?= $right; ?>"><?= esc($money($row['gross'] ?? 0)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </td>
            <td style="width: 45%; vertical-align: top; padding-left: 16px;">
                <table style="width: 100%; border-collapse: collapse;">
                    <?php if ($vatPayer) : ?>
                        <tr><td style="padding: 2px 0;"><?= esc($t('totalNet')); ?></td><td style="text-align: right;"><?= esc($money($totals['net'] ?? 0)); ?></td></tr>
                        <tr><td style="padding: 2px 0;"><?= esc($t('totalVat')); ?></td><td style="text-align: right;"><?= esc($money($totals['vat'] ?? 0)); ?></td></tr>
                    <?php endif; ?>
                    <tr><td style="padding: 4px 0; font-weight: bold; border-top: 2px solid <?= $accent; ?>;"><?= esc($t('total')); ?></td><td style="padding: 4px 0; text-align: right; font-weight: bold; border-top: 2px solid <?= $accent; ?>;" data-total><?= esc($money($totals['gross'] ?? 0)); ?></td></tr>
                    <?php if ((int) ($totals['prepaid'] ?? 0) !== 0) : ?>
                        <tr><td style="padding: 2px 0;"><?= esc($t('prepaid')); ?></td><td style="text-align: right;"><?= esc($money($totals['prepaid'] ?? 0)); ?></td></tr>
                    <?php endif; ?>
                    <tr><td style="padding: 4px 0; font-family: <?= $titleFont; ?>; font-size: 11pt; font-weight: bold; color: <?= $accent; ?>;"><?= esc($t($invoice->isCreditNote() ? 'refund' : 'payable')); ?></td><td style="padding: 4px 0; text-align: right; font-size: 11pt; font-weight: bold; color: <?= $accent; ?>;" data-payable><?= esc($money($totals['payable'] ?? 0)); ?></td></tr>
                </table>
            </td>
        </tr>
    </table>

    <?php if (($payment['paid'] ?? false) === true) : ?>
        <p style="margin-top: 12px; font-size: 8pt; color: <?= $muted; ?>;" data-paid><?= esc($t('paid')); ?></p>
    <?php endif; ?>

    <?php if ($text($data, 'reason') !== '') : ?>
        <p style="margin-top: 12px;"><?= esc($t('reason')); ?>: <?= esc($text($data, 'reason')); ?></p>
    <?php endif; ?>
    <?php if ($text($seller, 'trade_register') !== '' || $text($seller, 'footer') !== '') : ?>
        <div style="margin-top: 24px; padding-top: 6px; border-top: 1px solid <?= $border; ?>; font-size: 7.5pt; color: <?= $muted; ?>; line-height: 1.35; page-break-inside: avoid;" data-page-footer>
            <?php if ($text($seller, 'trade_register') !== '') : ?><div data-trade-register><?= esc($text($seller, 'trade_register')); ?></div><?php endif; ?>
            <?php if ($text($seller, 'footer') !== '') : ?><div style="white-space: pre-line;" data-footer><?= esc($text($seller, 'footer')); ?></div><?php endif; ?>
        </div>
    <?php endif; ?>
</body>
</html>
