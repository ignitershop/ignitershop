<?php

/**
 * How to pay, in the confirmation e-mail. The payment QR code is a PNG
 * attached inline (cid:), as many mail clients block SVG and data URIs.
 *
 * @var array{message: string, rows: list<array{key: string, label: string, value: string, copy: string|null}>, qr: \IgniterShop\Payments\Data\PaymentQr|null} $instructions
 * @var string|null                                                                                          $qrImageSrc
 */
$mailFont = config('Mail')->emailTheme()['font'];
?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; margin: 0 0 24px; background-color: #fafaf9; border: 1px solid #e7e5e4; border-radius: 8px;">
    <tr>
        <td style="padding: 16px; font-family: <?= $mailFont; ?>; font-size: 14px; line-height: 20px; color: #1c1917;">
            <p style="margin: 0 0 8px; font-weight: bold;"><?= esc(lang('Orders.payment.title')); ?></p>
            <p style="margin: 0 0 12px;"><?= esc($instructions['message']); ?></p>
            <?php foreach ($instructions['rows'] as $row) : ?>
                <p style="margin: 0;"><span style="color: #57534e;"><?= esc($row['label']); ?>:</span> <strong<?= ($row['key'] ?? null) === 'iban' ? ' style="white-space: nowrap;"' : ''; ?>><?= esc($row['value']); ?></strong></p>
            <?php endforeach; ?>
            <?php if ($qrImageSrc !== null && $instructions['qr'] !== null) : ?>
                <p style="margin: 16px 0 4px;" data-payment-qr>
                    <img src="<?= esc($qrImageSrc); ?>" width="160" height="160" alt="<?= esc($instructions['qr']->label); ?>" style="display: block; width: 160px; height: 160px; border: 0;">
                </p>
                <p style="margin: 0; font-size: 12px; line-height: 16px; color: #57534e;"><?= esc($instructions['qr']->caption); ?></p>
            <?php endif; ?>
        </td>
    </tr>
</table>
