<?php

/**
 * Who triggered the e-mail, shared by all auth e-mails.
 *
 * @var CodeIgniter\Shield\Entities\User $user
 * @var string                           $ipAddress
 * @var string                           $userAgent
 * @var string                           $date
 */
$mailFont = config('Mail')->emailTheme()['font'];
?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; margin-top: 32px; border-top: 1px solid #e7e5e4;">
    <tr>
        <td style="padding-top: 16px; font-family: <?= $mailFont; ?>; font-size: 13px; line-height: 20px; color: #78716c;">
            <strong style="color: #44403c;"><?= esc(lang('Auth.emailInfo')); ?></strong><br>
            <?= esc(lang('Auth.username')); ?>: <?= esc($user->username ?? ''); ?><br>
            <?= esc(lang('Auth.emailIpAddress')); ?> <?= esc($ipAddress); ?><br>
            <?= esc(lang('Auth.emailDevice')); ?> <?= esc($userAgent); ?><br>
            <?= esc(lang('Auth.emailDate')); ?> <?= esc($date); ?>
        </td>
    </tr>
    <tr>
        <td style="padding-top: 16px; font-family: <?= $mailFont; ?>; font-size: 13px; line-height: 20px; color: #78716c;">
            <?= esc(lang('Users.emailIgnore')); ?>
        </td>
    </tr>
</table>
