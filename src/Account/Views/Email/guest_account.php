<?php

/**
 * @var \IgniterShop\Orders\Entities\Order $order
 * @var string                             $link
 * @var int                                $minutes
 * @var string                             $ipAddress
 * @var string                             $userAgent
 * @var string                             $date
 */
?>
<?= $this->extend('IgniterShop\Users\Views\Email\layout'); ?>

<?= $this->section('title'); ?><?= esc(lang('Account.guest.mailSubject')); ?><?= $this->endSection(); ?>
<?= $this->section('customer'); ?>1<?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<p style="margin: 0 0 24px;"><?= esc(lang('Account.guest.mailBody', [$order->number, $minutes])); ?></p>
<?php $theme = config('Mail')->emailTheme(); ?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 0 auto;">
    <tr>
        <td align="center" bgcolor="<?= $theme['button']; ?>" style="border-radius: 6px;">
            <a href="<?= esc($link); ?>" style="display: inline-block; padding: 12px 24px; font-family: <?= $theme['font']; ?>; font-size: 15px; font-weight: bold; color: <?= $theme['buttonText']; ?>; text-decoration: none; border-radius: 6px;"><?= esc(lang('Account.guest.mailButton')); ?></a>
        </td>
    </tr>
</table>
<p style="margin: 24px 0 0; font-size: 13px; line-height: 20px; color: <?= $theme['muted']; ?>; word-break: break-all;"><?= esc($link); ?></p>
<p style="margin: 24px 0 0; font-size: 13px; line-height: 20px; color: <?= $theme['muted']; ?>;"><?= esc(lang('Account.guest.mailIgnore')); ?></p>
<?= $this->endSection(); ?>
