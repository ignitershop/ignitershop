<?php
/**
 * @var IgniterShop\Pages\ViewModels\PageView $page
 * @var IgniterShop\Shop\ViewModels\PageMeta  $meta
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= $page->documentTitle(); // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('head'); ?>
<?= $this->setVar('meta', $meta)->include('IgniterShop\Shop\Views\Shop\_meta'); ?>
<?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-4 py-8">
    <h1 class="text-4xl sm:text-5xl"><?= esc($page->title); ?></h1>
    <div class="mt-6 space-y-4 leading-relaxed text-stone-800">
        <?= $page->bodyHtml(); // escaped by PlainText ?>
    </div>
</main>
<?= $this->endSection(); ?>
