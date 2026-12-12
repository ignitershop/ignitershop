<?php

/**
 * @var CodeIgniter\Shield\Entities\User $user
 * @var string                           $ipAddress
 * @var string                           $userAgent
 * @var string                           $date
 */
?>
<?= $this->extend('IgniterShop\Users\Views\Email\layout'); ?>

<?= $this->section('title'); ?><?= esc(lang('Users.passwordSetNotice.subject')); ?><?= $this->endSection(); ?>
<?= $this->section('customer'); ?>1<?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<p style="margin: 0;"><?= esc(lang('Users.passwordSetNotice.body')); ?></p>
<?= $this->endSection(); ?>
