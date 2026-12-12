<?php

/** @var string $token */
$link = url_to('verify-magic-link') . '?token=' . urlencode($token);
?>
<?= $this->extend('IgniterShop\Users\Views\Email\layout'); ?>

<?= $this->section('title'); ?><?= lang('Auth.magicLinkSubject'); ?><?= $this->endSection(); ?>
<?= $this->section('customer'); ?>1<?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<?php // The lifetime is rounded up to whole minutes, the plural needs a whole number. ?>
<p style="margin: 0 0 24px;"><?= esc(lang('Users.magicLinkMailBody', [(int) ceil(setting('Auth.magicLinkLifetime') / 60)])); ?></p>
<?php $theme = config('Mail')->emailTheme(); ?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 0 auto;">
    <tr>
        <td align="center" bgcolor="<?= $theme['button']; ?>" style="border-radius: 6px;">
            <a href="<?= esc($link); ?>" style="display: inline-block; padding: 12px 24px; font-family: <?= $theme['font']; ?>; font-size: 15px; font-weight: bold; color: <?= $theme['buttonText']; ?>; text-decoration: none; border-radius: 6px;"><?= esc(lang('Auth.login')); ?></a>
        </td>
    </tr>
</table>
<p style="margin: 24px 0 0; font-size: 13px; line-height: 20px; color: <?= $theme['muted']; ?>; word-break: break-all;"><?= esc($link); ?></p>
<?= $this->endSection(); ?>
