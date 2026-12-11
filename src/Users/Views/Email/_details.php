<?php

/**
 * Who triggered the e-mail, shared by all auth e-mails.
 *
 * @var CodeIgniter\Shield\Entities\User $user
 * @var string                           $ipAddress
 * @var string                           $userAgent
 * @var string                           $date
 */
$theme    = config('Mail')->emailTheme();
$mailFont = $theme['font'];
// A view that is not about the account the e-mail goes to (the staff invite) leaves the username out
$username = trim($this->renderSection('hideUsername')) === '1' ? '' : trim((string) ($user->username ?? ''));
?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; margin-top: 32px; border-top: 1px solid <?= $theme['border']; ?>;">
    <tr>
        <td style="padding-top: 16px; font-family: <?= $mailFont; ?>; font-size: 13px; line-height: 20px; color: <?= $theme['muted']; ?>;">
            <strong style="color: <?= $theme['text']; ?>;"><?= esc(lang('Users.emailDetails.who')); ?>:</strong><br>
            <?php if ($username !== '') : ?>
                <?= esc(lang('Users.emailDetails.username')); ?>: <?= esc($username); ?><br>
            <?php endif; ?>
            <?= esc(lang('Users.emailDetails.ip')); ?>: <?= esc($ipAddress); ?><br>
            <?= esc(lang('Users.emailDetails.device')); ?>: <?= esc($userAgent); ?><br>
            <?= esc(lang('Users.emailDetails.date')); ?>: <?= esc($date); ?>
        </td>
    </tr>
    <tr>
        <td style="padding-top: 16px; font-family: <?= $mailFont; ?>; font-size: 13px; line-height: 20px; color: <?= $theme['muted']; ?>;">
            <?= esc(lang('Users.emailIgnore')); ?>
        </td>
    </tr>
</table>
