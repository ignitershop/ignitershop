<?php

/**
 * @var string $link
 * @var int    $days
 */
?>
<?= $this->extend('IgniterShop\Users\Views\Email\layout'); ?>

<?= $this->section('title'); ?><?= lang('Users.staff.invite.subject'); ?><?= $this->endSection(); ?>

<?= $this->section('hideUsername'); ?>1<?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<p style="margin: 0 0 16px;"><?= esc(lang('Users.staff.invite.body', [(string) setting('Shop.name')])); ?></p>
<p style="margin: 0 0 24px;"><?= esc(lang('Users.staff.invite.validity', [$days])); ?></p>
<?php $theme = config('Mail')->emailTheme(); ?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 0 auto;">
    <tr>
        <td align="center" bgcolor="<?= $theme['button']; ?>" style="border-radius: 6px;">
            <a href="<?= esc($link, 'attr'); ?>" style="display: inline-block; padding: 12px 24px; font-family: <?= $theme['font']; ?>; font-size: 15px; font-weight: bold; color: <?= $theme['buttonText']; ?>; text-decoration: none; border-radius: 6px;"><?= esc(lang('Users.staff.invite.button')); ?></a>
        </td>
    </tr>
</table>
<p style="margin: 24px 0 0; font-size: 13px; line-height: 20px; color: <?= $theme['muted']; ?>; word-break: break-all;"><?= esc($link); ?></p>
<?= $this->endSection(); ?>
