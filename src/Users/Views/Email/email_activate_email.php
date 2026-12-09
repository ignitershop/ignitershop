<?php

/** @var string $code */
?>
<?= $this->extend('IgniterShop\Users\Views\Email\layout'); ?>

<?= $this->section('title'); ?><?= lang('Auth.emailActivateSubject'); ?><?= $this->endSection(); ?>
<?= $this->section('customer'); ?>1<?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<p style="margin: 0 0 16px;"><?= esc(lang('Auth.emailActivateMailBody')); ?></p>
<p style="margin: 0; padding: 16px; background-color: #f5f5f4; border-radius: 8px; text-align: center; font-family: 'Courier New', Courier, monospace; font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #1c1917;"><?= esc($code); ?></p>
<?= $this->endSection(); ?>
