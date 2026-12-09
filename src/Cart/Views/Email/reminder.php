<?php

/**
 * The abandoned cart reminder, in the shared e-mail frame (IgniterShop\Mail):
 * the lines, the restore button, then the reason, the unsubscribe link and
 * the seller in the footer.
 *
 * @var string                                                                                                          $subject
 * @var string                                                                                                          $locale
 * @var string                                                                                                          $brand          the shop's name
 * @var array<string, string>                                                                                           $seller         the seller's details (Seller settings)
 * @var list<array{name: string, variant: string|null, quantity: int, unitPrice: int, lineTotal: int, image: string|null}> $lines
 * @var int                                                                                                             $subtotal
 * @var string                                                                                                          $restoreUrl     signed, expiring
 * @var string                                                                                                          $unsubscribeUrl signed
 * @var string                                                                                                          $expires        when the restore link expires
 * @var int                                                                                                             $imageWidth
 */
$theme  = config('Mail')->emailTheme();
$font   = 'font-family: ' . $theme['font'] . ';';
$accent = $theme['button'];
ob_start();
?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc(lang('Cart.reminder.mail.heading')); ?></h1>
<p style="margin: 0 0 16px;"><?= esc(lang('Cart.reminder.mail.intro')); ?></p>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; margin: 0 0 16px; font-size: 14px; line-height: 20px;" data-reminder-lines>
    <?php foreach ($lines as $line) : ?>
        <tr>
            <td width="<?= esc((string) $imageWidth, 'attr'); ?>" style="padding: 8px 12px 8px 0; border-bottom: 1px solid #e7e5e4; vertical-align: top;">
                <?php if ($line['image'] !== null) : ?>
                    <img src="<?= esc($line['image'], 'attr'); ?>" width="<?= esc((string) $imageWidth, 'attr'); ?>" alt="<?= esc($line['name'], 'attr'); ?>" style="display: block; width: <?= esc((string) $imageWidth, 'attr'); ?>px; height: auto; border: 0; border-radius: 6px;">
                <?php endif; ?>
            </td>
            <td style="padding: 8px 12px 8px 0; border-bottom: 1px solid #e7e5e4; vertical-align: top;">
                <strong><?= esc($line['name']); ?></strong>
                <?php if ($line['variant'] !== null) : ?><br><span style="color: #57534e;"><?= esc($line['variant']); ?></span><?php endif; ?>
                <br><span style="color: #57534e;"><?= esc(lang('Cart.reminder.mail.quantity', [$line['quantity'], format_money($line['unitPrice'])])); ?></span>
            </td>
            <td align="right" style="padding: 8px 0; border-bottom: 1px solid #e7e5e4; vertical-align: top; white-space: nowrap;"><?= esc(format_money($line['lineTotal'])); ?></td>
        </tr>
    <?php endforeach; ?>
    <tr>
        <td></td>
        <td style="padding: 8px 12px 0 0; font-weight: bold;"><?= esc(lang('Cart.subtotal')); ?></td>
        <td align="right" style="padding: 8px 0 0; font-weight: bold; white-space: nowrap;"><?= esc(format_money($subtotal)); ?></td>
    </tr>
</table>
<p style="margin: 0 0 16px; font-size: 13px; color: #57534e;"><?= esc(lang('Cart.reminder.mail.priceNote')); ?></p>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 24px auto 8px;">
    <tr>
        <td align="center" bgcolor="<?= $accent; ?>" style="border-radius: 6px;">
            <a href="<?= esc($restoreUrl, 'attr'); ?>" style="display: inline-block; padding: 12px 24px; <?= $font; ?> font-size: 15px; font-weight: bold; color: <?= $theme['buttonText']; ?>; text-decoration: none; border-radius: 6px;" data-reminder-restore><?= esc(lang('Cart.reminder.mail.button')); ?></a>
        </td>
    </tr>
</table>
<p style="margin: 0; text-align: center; font-size: 13px; color: #57534e;"><?= esc(lang('Cart.reminder.mail.linkExpires', [$expires])); ?></p>
<?php
$content = (string) ob_get_clean();
ob_start();
?>
<br><a href="<?= esc($unsubscribeUrl, 'attr'); ?>" style="color: #78716c;" data-reminder-unsubscribe><?= esc(lang('Cart.reminder.mail.unsubscribe')); ?></a>
<?php if ($seller !== []) : ?>
    <?= view('IgniterShop\Mail\Views\Email\_seller', ['seller' => $seller], ['saveData' => false]); ?>
<?php endif; ?>
<?php $footerHtml = (string) ob_get_clean(); ?>
<?= view('IgniterShop\Mail\Views\Email\frame', [
    'subject'    => $subject,
    'locale'     => $locale,
    'brand'      => $brand,
    'content'    => $content,
    'action'     => null,
    'footer'     => lang('Cart.reminder.mail.why'),
    'footerHtml' => $footerHtml,
    'width'      => null,
    'customer'   => true,
], ['saveData' => false]); ?>
