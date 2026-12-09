<?php

use IgniterShop\Pages\Entities\Page;
use IgniterShop\Pages\ViewModels\PageVersion;

/**
 * @var Page              $page
 * @var string            $title
 * @var int               $version
 * @var list<PageVersion> $entries one per locale
 */
$heading = lang('Pages.admin.versionNumber', [$version]);
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $title . ' · ' . $heading; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-page-edit', $page->id); ?>"><?= esc($title); ?></a></div>
        <h2 class="page-title"><?= esc($heading); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php foreach ($entries as $entry): ?>
            <div class="card mb-3" id="locale-<?= esc($entry->locale, 'attr'); ?>">
                <div class="card-header">
                    <h3 class="card-title"><?= esc(\IgniterShop\Core\Libraries\LanguageNames::name($entry->locale)); ?> · <?= esc($entry->title); ?></h3>
                    <div class="card-actions text-secondary"><?= lang('Pages.admin.publishedAt', [$entry->publishedAt->toLocalizedString(lang('App.formats.dateTimeSeconds'))]); ?></div>
                </div>
                <div class="card-body">
                    <?= $entry->bodyHtml(); // escaped by PlainText ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?= $this->endSection(); ?>
