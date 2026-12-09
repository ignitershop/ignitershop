<?php

// A page that includes original.php and extends layout.php.
?>
<?= $this->extend('Tests\Support\Core\Views\layout'); ?>
<?= $this->section('body'); ?><?= $this->include('Tests\Support\Core\Views\original'); ?><?= $this->endSection(); ?>
