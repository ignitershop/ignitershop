<?php
/**
 * @var IgniterShop\Pages\ViewModels\PageView $page
 * @var string                            $canonical
 */

use IgniterShop\Shop\Libraries\ShareImage;

$description = $page->description();
$share       = ShareImage::default();
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= $page->documentTitle(); // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('head'); ?>
<?php if ($description !== ''): ?>
    <meta name="description" content="<?= esc($description); ?>">
<?php endif; ?>
    <link rel="canonical" href="<?= esc($canonical); ?>">
<?php if ($share !== null): ?>
<?= $this->setVar('share', $share)->include('IgniterShop\Shop\Views\Shop\_share_image'); ?>
<?php endif; ?>
<?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-4 py-8">
    <h1 class="text-4xl sm:text-5xl"><?= esc($page->title); ?></h1>
    <div class="mt-6 space-y-4 leading-relaxed text-stone-800">
        <?= $page->bodyHtml(); // escaped by PlainText ?>
    </div>
</main>
<?= $this->endSection(); ?>
