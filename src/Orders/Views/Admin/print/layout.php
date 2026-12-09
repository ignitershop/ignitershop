<?php

use Tatter\Assets\Asset;

/**
 * A page to print, without the admin around it: no sidebar, no htmx, no
 * Alpine. Its own stylesheet (assets/css/print.css) and a print button
 * (assets/js/print-page.js); opened in a new tab, so scripts run.
 */
?>
<!doctype html>
<html lang="<?= esc(service('request')->getLocale()); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= esc($this->renderSection('title')); ?></title>
    <?= Asset::createFromPath('css/print.css'); ?>
</head>
<body class="print-page">
<div class="print-toolbar">
    <button type="button" class="print-button" data-print><?= lang('Orders.print.print'); ?></button>
</div>
<?= $this->renderSection('main'); ?>
<?= Asset::createFromPath('js/print-page.js'); ?>
</body>
</html>
